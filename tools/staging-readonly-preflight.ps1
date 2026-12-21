[CmdletBinding()]
param ()

# Provision out of band, after infrastructure approval:
#   %ProgramData%\NikahConnect\StagingPreflight\approved-endpoint.json
#     {"environment":"staging","database":"nikah_connect_staging","driver":"<approved>","host":"<approved>","port":<approved>,"phpSha256":"<64 hex>","phpIniSha256":"<64 hex>"}
#   C:\ProgramData\NikahConnect\StagingPreflight\laravel-deployment.json
#     Signed UTF-8 JSON v2: {"version":2,"laravelFiles":[{"path":"artisan","sha256":"<64 hex>"},...],"phpRuntimeFiles":[{"path":"php.exe","sha256":"<64 hex>"},{"path":"php.ini","sha256":"<64 hex>"},{"path":"ext/php_example.dll","sha256":"<64 hex>"},...]}
#   C:\ProgramData\NikahConnect\StagingPreflight\laravel-deployment.sig
#     Detached raw RSA/SHA-256 PKCS#1 v1.5 signature over the exact manifest bytes.
#   C:\ProgramData\NikahConnect\Trust\laravel-release-public.xml
#     Provisioned RSA public key XML; never sourced from either manifest.
#   C:\ProgramData\NikahConnect\Trust\staging-readonly-preflight.sha256
#     Independently provisioned 64-hex SHA-256 digest of this exact launcher.
#     Protect this file and its parent path with the same restricted ACL policy.
#   Windows Generic Credential target NikahConnect/Staging/ReadOnlyDatabase
#     Credential username = the approved read-only DB account; blob = UTF-16LE password.
# This launcher intentionally creates neither configuration nor credentials.

$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest

$projectRoot = 'C:\xampp\htdocs\Pos_Project\nikah-connect'
$trustedPhpPath = 'C:\xampp\php\php.exe'
$trustedPhpIniPath = 'C:\xampp\php\php.ini'
$trustedPhpIniScanPath = 'C:\ProgramData\NikahConnect\StagingPreflight\empty-php-scan'
$stagingProfilePath = Join-Path $projectRoot '.env.staging'
$bootstrapCachePath = Join-Path $projectRoot 'bootstrap/cache'
$defaultConfigCachePath = Join-Path $projectRoot 'bootstrap/cache/config.php'
$approvedEndpointPath = 'C:\ProgramData\NikahConnect\StagingPreflight\approved-endpoint.json'
$approvedEndpointSignaturePath = 'C:\ProgramData\NikahConnect\StagingPreflight\approved-endpoint.sig'
$endpointPublicKeyPath = 'C:\ProgramData\NikahConnect\Trust\staging-endpoint-public.xml'
$deploymentManifestPath = 'C:\ProgramData\NikahConnect\StagingPreflight\laravel-deployment.json'
$deploymentSignaturePath = 'C:\ProgramData\NikahConnect\StagingPreflight\laravel-deployment.sig'
$deploymentPublicKeyPath = 'C:\ProgramData\NikahConnect\Trust\laravel-release-public.xml'
$launcherDigestPath = 'C:\ProgramData\NikahConnect\Trust\staging-readonly-preflight.sha256'
$credentialTarget = 'NikahConnect/Staging/ReadOnlyDatabase'
$expectedDatabase = 'nikah_connect_staging'

function Stop-Safely([string] $Message) {
    [Console]::Error.WriteLine($Message)
    exit 2
}

function Assert-RestrictedAcl([string] $Path) {
    $trustedWriteSids = @('S-1-5-18', 'S-1-5-32-544')
    $trustedOwners = @('S-1-5-18', 'S-1-5-32-544')
    $writeRights = [System.Security.AccessControl.FileSystemRights]::Write -bor
        [System.Security.AccessControl.FileSystemRights]::Modify -bor
        [System.Security.AccessControl.FileSystemRights]::FullControl -bor
        [System.Security.AccessControl.FileSystemRights]::CreateFiles -bor
        [System.Security.AccessControl.FileSystemRights]::CreateDirectories -bor
        [System.Security.AccessControl.FileSystemRights]::Delete -bor
        [System.Security.AccessControl.FileSystemRights]::DeleteSubdirectoriesAndFiles -bor
        [System.Security.AccessControl.FileSystemRights]::ChangePermissions -bor
        [System.Security.AccessControl.FileSystemRights]::TakeOwnership

    $fullPath = [System.IO.Path]::GetFullPath($Path)
    $root = [System.IO.Path]::GetPathRoot($fullPath)
    $relative = $fullPath.Substring($root.Length).TrimStart('\')
    $currentPath = $root
    foreach ($part in ($relative -split '[\\/]')) {
        if ([string]::IsNullOrEmpty($part)) { continue }
        $currentPath = Join-Path $currentPath $part
        if (-not (Test-Path -LiteralPath $currentPath)) { continue }
        $acl = Get-Acl -LiteralPath $currentPath
        $item = Get-Item -LiteralPath $currentPath -Force
        if (($item.Attributes -band [System.IO.FileAttributes]::ReparsePoint) -ne 0) {
            throw 'Reparse points are not allowed in protected Staging paths.'
        }

        $ownerSid = $acl.GetOwner([System.Security.Principal.SecurityIdentifier]).Value
        if ($ownerSid -notin $trustedOwners) {
            throw 'A protected Staging path has an untrusted owner.'
        }

        foreach ($rule in $acl.GetAccessRules($true, $true, [System.Security.Principal.SecurityIdentifier])) {
            if ($rule.AccessControlType -ne [System.Security.AccessControl.AccessControlType]::Allow) {
                continue
            }

            if (($rule.FileSystemRights -band $writeRights) -ne 0 -and $rule.IdentityReference.Value -notin $trustedWriteSids) {
                throw 'A protected Staging path grants write or ACL-control rights to an untrusted principal.'
            }
        }
    }

    return $fullPath
}

# This anchor is deliberately outside the project and deployment manifest tree.
# Infrastructure must provision/update it out of band from the approved release.
# Keep the launcher file open without write/delete sharing through process exit:
# this closes the post-check replacement window for ordinary Windows writers.
$selfIntegrityLocks = New-Object System.Collections.ArrayList
try {
    $expectedLauncherPath = Join-Path $projectRoot 'tools/staging-readonly-preflight.ps1'
    if (-not [string]::Equals(
        [System.IO.Path]::GetFullPath($PSCommandPath),
        [System.IO.Path]::GetFullPath($expectedLauncherPath),
        [StringComparison]::OrdinalIgnoreCase
    )) { throw 'Launcher is not running from the pinned project path.' }

    $launcherPath = Assert-RestrictedAcl -Path $expectedLauncherPath
    $digestPath = Assert-RestrictedAcl -Path $launcherDigestPath
    if (-not (Test-Path -LiteralPath $launcherPath -PathType Leaf) -or
        -not (Test-Path -LiteralPath $digestPath -PathType Leaf)) {
        throw 'Launcher integrity anchor or launcher file is missing.'
    }
    $launcherStream = [System.IO.File]::Open(
        $launcherPath, [System.IO.FileMode]::Open, [System.IO.FileAccess]::Read, [System.IO.FileShare]::Read
    )
    [void]$selfIntegrityLocks.Add($launcherStream)
    if (([System.IO.File]::GetAttributes($launcherPath) -band [System.IO.FileAttributes]::ReparsePoint) -ne 0) {
        throw 'Launcher integrity target must not be a reparse point.'
    }
    $digestStream = [System.IO.File]::Open(
        $digestPath, [System.IO.FileMode]::Open, [System.IO.FileAccess]::Read, [System.IO.FileShare]::Read
    )
    [void]$selfIntegrityLocks.Add($digestStream)
    if (([System.IO.File]::GetAttributes($digestPath) -band [System.IO.FileAttributes]::ReparsePoint) -ne 0) {
        throw 'Launcher integrity anchor must not be a reparse point.'
    }
    $digestReader = New-Object System.IO.StreamReader($digestStream, [System.Text.Encoding]::ASCII, $false, 128, $true)
    try { $expectedDigest = $digestReader.ReadToEnd().Trim() } finally { $digestReader.Dispose() }
    if ($expectedDigest -notmatch '\A[A-Fa-f0-9]{64}\z') {
        throw 'Launcher integrity anchor has an invalid format.'
    }
    $sha256 = [System.Security.Cryptography.SHA256]::Create()
    try {
        $actualDigest = ([BitConverter]::ToString($sha256.ComputeHash($launcherStream))).Replace('-', '').ToLowerInvariant()
    } finally { $sha256.Dispose() }
    if ($actualDigest -cne $expectedDigest.ToLowerInvariant()) {
        throw 'Launcher SHA-256 integrity verification failed.'
    }
} catch {
    foreach ($stream in $selfIntegrityLocks) { $stream.Dispose() }
    Stop-Safely 'Launcher integrity verification failed; no credentials or child process were started.'
}

function Assert-RestrictedTree([string] $Path) {
    $rootPath = Assert-RestrictedAcl -Path $Path
    if (-not (Test-Path -LiteralPath $rootPath -PathType Container)) {
        throw 'A required protected directory is missing.'
    }

    foreach ($item in Get-ChildItem -LiteralPath $rootPath -Force -Recurse -ErrorAction Stop) {
        if (($item.Attributes -band [System.IO.FileAttributes]::ReparsePoint) -ne 0) {
            throw 'Reparse points are not allowed in protected PHP/Laravel trees.'
        }
        $null = Assert-RestrictedAcl -Path $item.FullName
    }
}

function Open-ReadLockedFile([string] $Path) {
    $canonicalPath = Assert-RestrictedAcl -Path $Path
    if (-not (Test-Path -LiteralPath $canonicalPath -PathType Leaf)) {
        throw 'A required protected file is missing.'
    }

    $stream = [System.IO.File]::Open(
        $canonicalPath,
        [System.IO.FileMode]::Open,
        [System.IO.FileAccess]::Read,
        [System.IO.FileShare]::Read
    )
    if (($stream.SafeFileHandle -eq $null) -or $stream.SafeFileHandle.IsInvalid) {
        $stream.Dispose()
        throw 'Unable to lock a required protected file for read-only use.'
    }
    if (([System.IO.File]::GetAttributes($canonicalPath) -band [System.IO.FileAttributes]::ReparsePoint) -ne 0) {
        $stream.Dispose()
        throw 'A protected file became a reparse point.'
    }

    return $stream
}

function Open-ReadLockedDirectory([string] $Path) {
    $canonicalPath = Assert-RestrictedAcl -Path $Path
    if (-not (Test-Path -LiteralPath $canonicalPath -PathType Container)) {
        throw 'A required protected directory is missing.'
    }
    $handle = [NikahConnect.Staging.DirectoryLock]::Open($canonicalPath)
    if ($null -eq $handle -or $handle.IsInvalid) {
        if ($handle) { $handle.Dispose() }
        throw 'Unable to lock a protected directory against entry replacement.'
    }
    return $handle
}

function Read-StrictProfile([System.IO.Stream] $Stream) {
    $requiredDatabase = @('DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE')
    # Laravel configuration keys observed in this project's config tree. Values
    # that can introduce another connection or external credential are excluded.
    $allowedLaravel = @(
        'APP_NAME', 'APP_ENV', 'APP_DEBUG', 'APP_URL', 'APP_KEY',
        'APP_LOCALE', 'APP_FALLBACK_LOCALE', 'APP_FAKER_LOCALE',
        'LOG_CHANNEL', 'LOG_STACK', 'LOG_DEPRECATIONS_CHANNEL', 'LOG_DEPRECATIONS_TRACE',
        'LOG_LEVEL', 'LOG_DAILY_DAYS', 'LOG_STDERR_FORMATTER', 'LOG_SYSLOG_FACILITY',
        'SESSION_DRIVER', 'SESSION_LIFETIME', 'SESSION_EXPIRE_ON_CLOSE', 'SESSION_ENCRYPT',
        'SESSION_TABLE', 'SESSION_STORE', 'SESSION_PATH', 'SESSION_DOMAIN',
        'SESSION_SECURE_COOKIE', 'SESSION_HTTP_ONLY', 'SESSION_SAME_SITE',
        'SESSION_PARTITIONED_COOKIE',
        'PROFILE_MINIMUM_MARRIAGE_AGE', 'PROFILE_MAX_PHOTOS'
    )
    $allowed = @($requiredDatabase + $allowedLaravel)
    $values = @{}
    $seen = @{}
    $Stream.Position = 0
    $reader = New-Object System.IO.StreamReader($Stream, [System.Text.Encoding]::UTF8, $true, 1024, $true)

    try {
        while (($line = $reader.ReadLine()) -ne $null) {
            if ($line -match '^\s*(?:#|$)') { continue }
            if ($line -notmatch '^\s*(?:export\s+)?(?<key>[A-Za-z_][A-Za-z0-9_]*)\s*=\s*(?<value>[^\r\n]*?)\s*$') {
                throw 'Staging profile contains a malformed or unsupported line.'
            }

            $key = $Matches['key'].ToUpperInvariant()
            if ($seen.ContainsKey($key)) { throw "Duplicate environment setting [$key] in Staging profile." }
            $seen[$key] = $true
            if ($key -in @('DATABASE_URL', 'APP_CONFIG_CACHE', 'DB_URL', 'DB_SOCKET')) {
                throw "Disallowed alternate Laravel connection setting [$key] in Staging profile."
            }
            if ($key -in @('DB_USERNAME', 'DB_PASSWORD')) {
                throw 'Credentials must come from Windows Credential Manager, not the Staging profile.'
            }
            if ($key -notin $allowed) {
                throw "Unauthorized or unknown environment setting [$key] in Staging profile."
            }
            $rawValue = $Matches['value']
            $value = $rawValue
            if ($rawValue -match '^(?<quote>["''])(?<literal>[^"''`$\\]*)\k<quote>$') {
                $value = $Matches['literal']
            } elseif ($rawValue -match '["''`\s#$\\]') {
                throw "Environment setting [$key] is not in the accepted literal format."
            }
            if ($key -in $requiredDatabase -and [string]::IsNullOrWhiteSpace($value)) {
                throw "Required database setting [$key] is empty."
            }
            $values[$key] = $value
        }
    } finally {
        $reader.Dispose()
    }

    foreach ($key in @($requiredDatabase + @('APP_ENV', 'APP_DEBUG'))) {
        if (-not $values.ContainsKey($key)) { throw "Required Staging setting [$key] is missing." }
    }
    if ($values['DB_DATABASE'] -cne $expectedDatabase) {
        throw 'Staging profile database name does not match the required database.'
    }
    if ($values['DB_CONNECTION'] -notin @('mysql', 'mariadb')) {
        throw 'Staging profile driver must be an explicitly approved MySQL or MariaDB driver.'
    }
    if ($values['DB_HOST'] -notmatch '^[A-Za-z0-9.-]+$') {
        throw 'Staging profile host is not a valid approved DNS/IPv4 literal.'
    }
    if ($values['DB_PORT'] -notmatch '^[0-9]{1,5}$' -or [int]$values['DB_PORT'] -lt 1 -or [int]$values['DB_PORT'] -gt 65535) {
        throw 'Staging profile port is invalid.'
    }
    if ($values['APP_ENV'] -cne 'staging' -or $values['APP_DEBUG'] -cne 'false') {
        throw 'Staging profile must set APP_ENV=staging and APP_DEBUG=false exactly.'
    }

    return $values
}

function Read-StrictEndpoint(
    [System.IO.Stream] $Stream,
    [System.IO.Stream] $SignatureStream,
    [System.IO.Stream] $PublicKeyStream
) {
    $endpointBytes = Read-LockedBytes -Stream $Stream -MaximumBytes 65536
    $signatureBytes = Read-LockedBytes -Stream $SignatureStream -MaximumBytes 8192
    $publicKeyBytes = Read-LockedBytes -Stream $PublicKeyStream -MaximumBytes 16384
    $utf8Strict = New-Object System.Text.UTF8Encoding($false, $true)
    $keyText = $utf8Strict.GetString($publicKeyBytes)
    $keyPattern = '\A\s*<RSAKeyValue>\s*<Modulus>(?<modulus>[A-Za-z0-9+/=]+)</Modulus>\s*<Exponent>(?<exponent>[A-Za-z0-9+/=]+)</Exponent>\s*</RSAKeyValue>\s*\z'
    $keyMatch = [System.Text.RegularExpressions.Regex]::Match(
        $keyText, $keyPattern, [System.Text.RegularExpressions.RegexOptions]::CultureInvariant
    )
    if (-not $keyMatch.Success) { throw 'Trusted endpoint public key has an unsupported format.' }
    $rsa = New-Object System.Security.Cryptography.RSACryptoServiceProvider
    try {
        $parameters = New-Object System.Security.Cryptography.RSAParameters
        $parameters.Modulus = [Convert]::FromBase64String($keyMatch.Groups['modulus'].Value)
        $parameters.Exponent = [Convert]::FromBase64String($keyMatch.Groups['exponent'].Value)
        $rsa.ImportParameters($parameters)
        if ($rsa.KeySize -lt 3072 -or $signatureBytes.Length -ne [int]($rsa.KeySize / 8)) {
            throw 'Trusted endpoint key or signature has an invalid security size.'
        }
        $sha256Oid = [System.Security.Cryptography.CryptoConfig]::MapNameToOID('SHA256')
        if (-not $sha256Oid -or -not $rsa.VerifyData($endpointBytes, $sha256Oid, $signatureBytes)) {
            throw 'Approved endpoint signature verification failed.'
        }
    } finally { $rsa.Dispose() }
    $json = $utf8Strict.GetString($endpointBytes)

    # This exact flat-object grammar enforces unique keys, staging identity,
    # string endpoint labels, and a JSON integer (not a numeric string) for port.
    $pattern = @'
\A\s*\{\s*"environment"\s*:\s*"staging"\s*,\s*"database"\s*:\s*"(?<database>[A-Za-z0-9_]+)"\s*,\s*"driver"\s*:\s*"(?<driver>[A-Za-z0-9_]+)"\s*,\s*"host"\s*:\s*"(?<host>[A-Za-z0-9.-]+)"\s*,\s*"port"\s*:\s*(?<port>0|[1-9][0-9]*)\s*,\s*"phpSha256"\s*:\s*"(?<phpSha256>[A-Fa-f0-9]{64})"\s*,\s*"phpIniSha256"\s*:\s*"(?<phpIniSha256>[A-Fa-f0-9]{64})"\s*\}\s*\z
'@
    $match = [System.Text.RegularExpressions.Regex]::Match(
        $json,
        $pattern,
        [System.Text.RegularExpressions.RegexOptions]::CultureInvariant
    )
    if (-not $match.Success) { throw 'Approved endpoint manifest has invalid JSON shape, duplicate/unknown keys, or invalid value types.' }

    $port = 0
    if (-not [int]::TryParse($match.Groups['port'].Value, [ref]$port) -or $port -lt 1 -or $port -gt 65535) {
        throw 'Approved endpoint manifest port is outside the valid integer range.'
    }

    return @{
        database = $match.Groups['database'].Value
        driver = $match.Groups['driver'].Value
        host = $match.Groups['host'].Value
        port = $port
        phpSha256 = $match.Groups['phpSha256'].Value.ToLowerInvariant()
        phpIniSha256 = $match.Groups['phpIniSha256'].Value.ToLowerInvariant()
    }
}

function Read-LockedBytes([System.IO.Stream] $Stream, [int] $MaximumBytes) {
    if ($Stream.Length -lt 1 -or $Stream.Length -gt $MaximumBytes) {
        throw 'A signed deployment artifact has an invalid size.'
    }
    $Stream.Position = 0
    $memory = New-Object System.IO.MemoryStream
    try {
        $Stream.CopyTo($memory)
        if ($memory.Length -ne $Stream.Length) { throw 'A signed deployment artifact changed while being read.' }
        return ,$memory.ToArray()
    } finally {
        $memory.Dispose()
        $Stream.Position = 0
    }
}

function Read-StrictFileEntries([string] $Entries, [string] $BaseRoot) {
    $entryPattern = '\G\s*\{\s*"path"\s*:\s*"(?<path>[A-Za-z0-9_.\/-]+)"\s*,\s*"sha256"\s*:\s*"(?<hash>[A-Fa-f0-9]{64})"\s*\}\s*(?<comma>,?)'
    $entryRegex = New-Object System.Text.RegularExpressions.Regex(
        $entryPattern, [System.Text.RegularExpressions.RegexOptions]::CultureInvariant
    )
    $files = @{}
    $offset = 0
    $hasEntry = $false
    $rootPrefix = [System.IO.Path]::GetFullPath($BaseRoot).TrimEnd([char]92) + [string][char]92

    while ($offset -lt $Entries.Length) {
        $match = $entryRegex.Match($Entries, $offset)
        if (-not $match.Success -or $match.Index -ne $offset) {
            throw 'Signed deployment manifest contains malformed, duplicate-key, or unknown entry data.'
        }
        $hasEntry = $true
        $relativePath = $match.Groups['path'].Value
        $segments = $relativePath.Split('/')
        if ($relativePath.Contains([char]92) -or $segments.Count -eq 0 -or
            @($segments | Where-Object { $_ -in @('', '.', '..') -or $_.EndsWith('.') }).Count -gt 0) {
            throw 'Signed deployment manifest contains a non-canonical relative path.'
        }
        $candidate = [System.IO.Path]::GetFullPath((Join-Path $BaseRoot $relativePath.Replace('/', [string][char]92)))
        if (-not $candidate.StartsWith($rootPrefix, [StringComparison]::OrdinalIgnoreCase)) {
            throw 'Signed deployment manifest path escapes its pinned root.'
        }
        $key = $relativePath.ToLowerInvariant()
        if ($files.ContainsKey($key)) { throw 'Signed deployment manifest contains a duplicate file path.' }
        $files[$key] = $match.Groups['hash'].Value.ToLowerInvariant()

        $offset = $match.Index + $match.Length
        $remaining = $Entries.Substring($offset).Trim()
        if ($match.Groups['comma'].Value -eq ',') {
            if ([string]::IsNullOrEmpty($remaining)) { throw 'Signed deployment manifest has a trailing comma.' }
        } elseif (-not [string]::IsNullOrEmpty($remaining)) {
            throw 'Signed deployment manifest entries must be comma-separated.'
        }
    }
    if (-not $hasEntry) { throw 'Signed deployment manifest file list must not be empty.' }
    return $files
}

function Read-StrictDeploymentManifest {
    param(
        [System.IO.Stream] $ManifestStream,
        [System.IO.Stream] $SignatureStream,
        [System.IO.Stream] $PublicKeyStream
    )
    $manifestBytes = Read-LockedBytes -Stream $ManifestStream -MaximumBytes 16777216
    $signatureBytes = Read-LockedBytes -Stream $SignatureStream -MaximumBytes 8192
    $publicKeyBytes = Read-LockedBytes -Stream $PublicKeyStream -MaximumBytes 16384

    $utf8 = New-Object System.Text.UTF8Encoding($false, $true)
    $keyText = $utf8.GetString($publicKeyBytes)
    $keyPattern = '\A\s*<RSAKeyValue>\s*<Modulus>(?<modulus>[A-Za-z0-9+/=]+)</Modulus>\s*<Exponent>(?<exponent>[A-Za-z0-9+/=]+)</Exponent>\s*</RSAKeyValue>\s*\z'
    $keyMatch = [System.Text.RegularExpressions.Regex]::Match(
        $keyText, $keyPattern, [System.Text.RegularExpressions.RegexOptions]::CultureInvariant
    )
    if (-not $keyMatch.Success) { throw 'Trusted deployment public key is missing or has an unsupported format.' }

    $rsa = New-Object System.Security.Cryptography.RSACryptoServiceProvider
    try {
        $parameters = New-Object System.Security.Cryptography.RSAParameters
        $parameters.Modulus = [Convert]::FromBase64String($keyMatch.Groups['modulus'].Value)
        $parameters.Exponent = [Convert]::FromBase64String($keyMatch.Groups['exponent'].Value)
        $rsa.ImportParameters($parameters)
        if ($rsa.KeySize -lt 3072 -or $signatureBytes.Length -ne [int]($rsa.KeySize / 8)) {
            throw 'Trusted deployment key or signature has an invalid security size.'
        }
        $sha256Oid = [System.Security.Cryptography.CryptoConfig]::MapNameToOID('SHA256')
        if (-not $sha256Oid -or -not $rsa.VerifyData($manifestBytes, $sha256Oid, $signatureBytes)) {
            throw 'Laravel deployment signature verification failed.'
        }
    } finally {
        $rsa.Dispose()
    }

    $json = $utf8.GetString($manifestBytes)
    $outerPattern = '\A\s*\{\s*"version"\s*:\s*2\s*,\s*"laravelFiles"\s*:\s*\[(?<laravel>[\s\S]*?)\]\s*,\s*"phpRuntimeFiles"\s*:\s*\[(?<runtime>[\s\S]*?)\]\s*\}\s*\z'
    $outer = [System.Text.RegularExpressions.Regex]::Match(
        $json, $outerPattern, [System.Text.RegularExpressions.RegexOptions]::CultureInvariant
    )
    if (-not $outer.Success) { throw 'Signed Laravel deployment manifest has an invalid or unsupported v2 schema.' }

    return @{
        laravel = (Read-StrictFileEntries -Entries $outer.Groups['laravel'].Value -BaseRoot $projectRoot)
        phpRuntime = (Read-StrictFileEntries -Entries $outer.Groups['runtime'].Value -BaseRoot (Split-Path -Parent $trustedPhpPath))
    }
}

function Get-LockedFileHash([System.IO.Stream] $Stream) {
    $Stream.Position = 0
    $sha = [System.Security.Cryptography.SHA256]::Create()
    try { return ([BitConverter]::ToString($sha.ComputeHash($Stream))).Replace('-', '').ToLowerInvariant() }
    finally { $sha.Dispose(); $Stream.Position = 0 }
}

function Assert-BootstrapCacheIntegrity([hashtable] $Manifest) {
    # This project uses package/provider discovery; only signed generated cache
    # files are allowed. .gitignore is optional and must match the pinned bytes.
    # config.php remains explicitly forbidden by the checks below.
    $allowedCacheFiles = @('.gitignore', 'packages.php', 'services.php')
    $cacheRoot = [System.IO.Path]::GetFullPath($bootstrapCachePath).TrimEnd([char]92)
    $cachePrefix = $cacheRoot + [string][char]92
    $cacheDirectory = Get-Item -LiteralPath $cacheRoot -Force -ErrorAction Stop
    if (-not $cacheDirectory.PSIsContainer -or
        ($cacheDirectory.Attributes -band [System.IO.FileAttributes]::ReparsePoint) -ne 0) {
        throw 'Laravel bootstrap cache root is not a plain directory.'
    }
    if (-not $lockedDirectories.ContainsKey($cacheRoot)) {
        $directoryHandle = Open-ReadLockedDirectory -Path $cacheRoot
        [void]$readLocks.Add($directoryHandle)
        $lockedDirectories[$cacheRoot] = $true
    }

    $actual = @{}
    foreach ($entry in Get-ChildItem -LiteralPath $cacheRoot -Force -ErrorAction Stop) {
        if ($entry.PSIsContainer -or ($entry.Attributes -band [System.IO.FileAttributes]::ReparsePoint) -ne 0) {
            throw 'Laravel bootstrap cache contains a directory or reparse point.'
        }
        if ($entry.Name -notin $allowedCacheFiles) {
            throw 'Laravel bootstrap cache contains an entry outside its exact allowlist.'
        }
        $canonical = Assert-RestrictedAcl -Path $entry.FullName
        if (-not $canonical.StartsWith($cachePrefix, [StringComparison]::OrdinalIgnoreCase) -or
            [System.IO.Path]::GetDirectoryName($canonical) -ine $cacheRoot) {
            throw 'Laravel bootstrap cache entry is not a direct child of the pinned cache directory.'
        }
        $stream = Open-ReadLockedFile -Path $canonical
        [void]$readLocks.Add($stream)
        $lockedFiles[$canonical] = $stream
        if ($entry.Name -ceq '.gitignore') {
            $expectedIgnore = [System.Text.Encoding]::ASCII.GetBytes("*`r`n!.gitignore`r`n")
            $actualIgnore = Read-LockedBytes -Stream $stream -MaximumBytes 128
            if ([Convert]::ToBase64String($actualIgnore) -cne [Convert]::ToBase64String($expectedIgnore)) {
                throw 'Laravel bootstrap cache .gitignore does not match its pinned exact contents.'
            }
        } else {
            $expectedRelative = ('bootstrap/cache/' + $entry.Name).ToLowerInvariant()
            if (-not $Manifest.laravel.ContainsKey($expectedRelative)) {
                throw 'Laravel bootstrap cache file is absent from the signed release manifest.'
            }
            if ((Get-LockedFileHash -Stream $stream) -cne $Manifest.laravel[$expectedRelative]) {
                throw 'Laravel bootstrap cache file hash does not match the signed release manifest.'
            }
        }
        $actual[$entry.Name] = $true
    }
    # The RSA-verified deployment manifest's exact Laravel inventory decides
    # whether package/service cache files are present; neither is assumed.
    foreach ($required in @('packages.php', 'services.php')) {
        $key = ('bootstrap/cache/' + $required).ToLowerInvariant()
        if ($Manifest.laravel.ContainsKey($key) -ne $actual.ContainsKey($required)) {
            throw "Laravel bootstrap cache file [$required] presence differs from the signed manifest."
        }
    }

    # A directory handle opened with FILE_SHARE_READ governs opens of that
    # directory object; Windows sharing rules do not establish a documented
    # lock on every child name/namespace operation. File read handles above
    # prevent ordinary write/delete/rename of each verified file, but they do
    # not prevent creation of a new child. No supported, process-local lock in
    # this launcher can guarantee the namespace remains identical until PHP
    # starts. Fail closed before Credential Manager or PHP until a trusted
    # external bootstrap/OS policy supplies that guarantee.
    throw 'Bootstrap cache namespace cannot be held immutable through child execution; refusing database credentials and PHP launch.'
}

function Assert-LaravelDeploymentIntegrity([hashtable] $Manifest) {
    $rootPrefix = [System.IO.Path]::GetFullPath($projectRoot).TrimEnd([char]92) + [string][char]92
    $phpRoot = Split-Path -Parent $trustedPhpPath
    $phpRootPrefix = [System.IO.Path]::GetFullPath($phpRoot).TrimEnd([char]92) + [string][char]92
    $actualLaravelFiles = @{}
    $actualRuntimeFiles = @{}
    $candidateLaravelPaths = New-Object System.Collections.ArrayList
    $candidateRuntimePaths = New-Object System.Collections.ArrayList
    [void]$candidateLaravelPaths.Add((Join-Path $projectRoot 'artisan'))
    [void]$candidateRuntimePaths.Add($trustedPhpPath)
    [void]$candidateRuntimePaths.Add($trustedPhpIniPath)

    foreach ($tree in @('app', 'bootstrap', 'config', 'vendor', 'routes')) {
        $treePath = Join-Path $projectRoot $tree
        $pendingDirectories = New-Object System.Collections.ArrayList
        [void]$pendingDirectories.Add($treePath)
        $directoryIndex = 0
        while ($directoryIndex -lt $pendingDirectories.Count) {
            $directoryPath = [string]$pendingDirectories[$directoryIndex]
            $directoryIndex++
            $canonicalDirectory = Assert-RestrictedAcl -Path $directoryPath
            $directoryItem = Get-Item -LiteralPath $canonicalDirectory -Force
            if (($directoryItem.Attributes -band [System.IO.FileAttributes]::ReparsePoint) -ne 0) {
                throw 'Laravel executable directory inventory contains a reparse point.'
            }
            if (-not $lockedDirectories.ContainsKey($canonicalDirectory)) {
                $directoryHandle = Open-ReadLockedDirectory -Path $canonicalDirectory
                [void]$readLocks.Add($directoryHandle)
                $lockedDirectories[$canonicalDirectory] = $true
            }
            foreach ($childDirectory in Get-ChildItem -LiteralPath $canonicalDirectory -Directory -Force -ErrorAction Stop) {
                [void]$pendingDirectories.Add($childDirectory.FullName)
            }
        }
        foreach ($item in Get-ChildItem -LiteralPath $treePath -Filter '*.php' -File -Force -Recurse -ErrorAction Stop) {
            [void]$candidateLaravelPaths.Add($item.FullName)
        }
    }
    $pendingPhpDirectories = New-Object System.Collections.ArrayList
    [void]$pendingPhpDirectories.Add($phpRoot)
    $phpDirectoryIndex = 0
    while ($phpDirectoryIndex -lt $pendingPhpDirectories.Count) {
        $directoryPath = [string]$pendingPhpDirectories[$phpDirectoryIndex]
        $phpDirectoryIndex++
        $canonicalDirectory = Assert-RestrictedAcl -Path $directoryPath
        $directoryItem = Get-Item -LiteralPath $canonicalDirectory -Force
        if (($directoryItem.Attributes -band [System.IO.FileAttributes]::ReparsePoint) -ne 0) {
            throw 'PHP runtime directory inventory contains a reparse point.'
        }
        if (-not $lockedDirectories.ContainsKey($canonicalDirectory)) {
            $directoryHandle = Open-ReadLockedDirectory -Path $canonicalDirectory
            [void]$readLocks.Add($directoryHandle)
            $lockedDirectories[$canonicalDirectory] = $true
        }
        foreach ($childDirectory in Get-ChildItem -LiteralPath $canonicalDirectory -Directory -Force -ErrorAction Stop) {
            [void]$pendingPhpDirectories.Add($childDirectory.FullName)
        }
    }
    foreach ($item in Get-ChildItem -LiteralPath $phpRoot -Filter '*.dll' -File -Force -Recurse -ErrorAction Stop) {
        [void]$candidateRuntimePaths.Add($item.FullName)
    }

    foreach ($path in $candidateLaravelPaths) {
        $canonical = Assert-RestrictedAcl -Path ([string]$path)
        if (-not $canonical.StartsWith($rootPrefix, [StringComparison]::OrdinalIgnoreCase)) {
            throw 'A Laravel executable file is outside the pinned project root.'
        }
        $item = Get-Item -LiteralPath $canonical -Force
        if ($item.PSIsContainer -or ($item.Attributes -band [System.IO.FileAttributes]::ReparsePoint) -ne 0) {
            throw 'A Laravel executable file is missing or is a reparse point.'
        }
        $relative = $canonical.Substring($rootPrefix.Length).Replace([string][char]92, '/')
        $key = $relative.ToLowerInvariant()
        if ($actualLaravelFiles.ContainsKey($key)) { throw 'Laravel executable file inventory contains a duplicate path.' }
        $actualLaravelFiles[$key] = $canonical
    }

    foreach ($path in $candidateRuntimePaths) {
        $canonical = Assert-RestrictedAcl -Path ([string]$path)
        if (-not $canonical.StartsWith($phpRootPrefix, [StringComparison]::OrdinalIgnoreCase)) {
            throw 'A PHP runtime file is outside the pinned PHP installation.'
        }
        $item = Get-Item -LiteralPath $canonical -Force
        if ($item.PSIsContainer -or ($item.Attributes -band [System.IO.FileAttributes]::ReparsePoint) -ne 0) {
            throw 'A PHP runtime file is missing or is a reparse point.'
        }
        $relative = $canonical.Substring($phpRootPrefix.Length).Replace([string][char]92, '/')
        $key = $relative.ToLowerInvariant()
        if ($actualRuntimeFiles.ContainsKey($key)) { throw 'PHP runtime file inventory contains a duplicate path.' }
        $actualRuntimeFiles[$key] = $canonical
    }

    foreach ($pair in @(
        @{ actual = $actualLaravelFiles; expected = $Manifest.laravel; label = 'Laravel' },
        @{ actual = $actualRuntimeFiles; expected = $Manifest.phpRuntime; label = 'PHP runtime' }
    )) {
        if ($pair.actual.Count -ne $pair.expected.Count) {
            throw "$($pair.label) signed manifest does not exactly cover the runtime file inventory."
        }
        foreach ($key in $pair.actual.Keys) {
            if (-not $pair.expected.ContainsKey($key)) {
                throw "$($pair.label) signed manifest omits or adds a runtime file."
            }
            $canonical = $pair.actual[$key]
            if ($lockedFiles.ContainsKey($canonical)) {
                $stream = $lockedFiles[$canonical]
            } else {
                $stream = Open-ReadLockedFile -Path $canonical
                [void]$readLocks.Add($stream)
                $lockedFiles[$canonical] = $stream
            }
            if ((Get-LockedFileHash -Stream $stream) -cne $pair.expected[$key]) {
                throw "$($pair.label) runtime file hash does not match the signed manifest."
            }
        }
    }
}

function Assert-SafePhpIni([System.IO.Stream] $Stream, [hashtable] $RuntimeManifest) {
    $Stream.Position = 0
    $reader = New-Object System.IO.StreamReader($Stream, [System.Text.Encoding]::UTF8, $true, 1024, $true)
    $expectedExtensionDirectory = [System.IO.Path]::GetFullPath((Join-Path (Split-Path -Parent $trustedPhpPath) 'ext'))
    $seenExtensionDirectory = $false
    $loadedExtensions = @{}
    try {
        while (($line = $reader.ReadLine()) -ne $null) {
            if ($line -match '^\s*;') { continue }
            if ($line -match '^\s*auto_(?:prepend|append)_file\s*=\s*(?<value>.*?)\s*(?:;.*)?$') {
                $value = $Matches['value'].Trim().Trim('"', "'")
                if (-not [string]::IsNullOrWhiteSpace($value)) {
                    throw 'PHP auto_prepend_file/auto_append_file must be disabled.'
                }
            }
            if ($line -match '^\s*extension_dir\s*=\s*(?<value>.*?)\s*(?:;.*)?$') {
                if ($seenExtensionDirectory) { throw 'PHP extension_dir is declared more than once.' }
                $seenExtensionDirectory = $true
                $value = $Matches['value'].Trim().Trim('"', "'")
                $normalizedValue = $value.Replace('/', [string][char]92).TrimEnd([char]92)
                if ($normalizedValue -ine 'ext' -and
                    -not [string]::Equals(
                        [System.IO.Path]::GetFullPath($normalizedValue),
                        $expectedExtensionDirectory,
                        [StringComparison]::OrdinalIgnoreCase
                    )) {
                    throw 'PHP extension_dir must resolve to the pinned PHP ext directory.'
                }
            }
            if ($line -match '^\s*(?:zend_)?extension(?:_ts)?\s*=\s*(?<value>.*?)\s*(?:;.*)?$') {
                $extensionName = $Matches['value'].Trim().Trim('"', "'")
                if ($extensionName -match '[\\/:\s]' -or [string]::IsNullOrWhiteSpace($extensionName)) {
                    throw 'PHP extension directive must name a DLL in the pinned ext directory.'
                }
                if ($extensionName -notmatch '\.dll$') {
                    if ($extensionName -match '^php_') { $extensionName += '.dll' }
                    else { $extensionName = 'php_' + $extensionName + '.dll' }
                }
                $extensionKey = ('ext/' + $extensionName).ToLowerInvariant()
                if ($loadedExtensions.ContainsKey($extensionKey)) { throw 'PHP extension is configured more than once.' }
                $loadedExtensions[$extensionKey] = $true
                if (-not $seenExtensionDirectory -or -not $RuntimeManifest.ContainsKey($extensionKey)) {
                    throw 'A configured PHP extension is absent from the signed runtime manifest.'
                }
            }
        }
    } finally {
        $reader.Dispose()
    }
}

if (-not ('NikahConnect.Staging.DirectoryLock' -as [type])) {
    Add-Type -TypeDefinition @'
using System;
using System.Runtime.InteropServices;
using Microsoft.Win32.SafeHandles;

namespace NikahConnect.Staging {
    public static class DirectoryLock {
        [DllImport("kernel32.dll", EntryPoint = "CreateFileW", CharSet = CharSet.Unicode, SetLastError = true)]
        private static extern SafeFileHandle CreateFile(
            string path, UInt32 desiredAccess, UInt32 shareMode, IntPtr securityAttributes,
            UInt32 creationDisposition, UInt32 flagsAndAttributes, IntPtr templateFile);

        public static SafeFileHandle Open(string path) {
            const UInt32 FILE_READ_ATTRIBUTES = 0x80;
            const UInt32 FILE_SHARE_READ = 0x1;
            const UInt32 OPEN_EXISTING = 3;
            const UInt32 FILE_FLAG_BACKUP_SEMANTICS = 0x02000000;
            SafeFileHandle handle = CreateFile(path, FILE_READ_ATTRIBUTES, FILE_SHARE_READ,
                IntPtr.Zero, OPEN_EXISTING, FILE_FLAG_BACKUP_SEMANTICS, IntPtr.Zero);
            if (handle == null || handle.IsInvalid) {
                if (handle != null) handle.Dispose();
                throw new InvalidOperationException("Unable to lock a protected directory.");
            }
            return handle;
        }
    }
}
'@ -ErrorAction Stop | Out-Null
}

$readLocks = New-Object System.Collections.ArrayList
$lockedFiles = @{}
$lockedDirectories = @{}
try {
    $expectedLauncher = Join-Path $projectRoot 'tools/staging-readonly-preflight.ps1'
    $criticalFiles = @(
        $expectedLauncher, $stagingProfilePath, $approvedEndpointPath,
        $approvedEndpointSignaturePath, $endpointPublicKeyPath,
        $deploymentManifestPath, $deploymentSignaturePath, $deploymentPublicKeyPath,
        $trustedPhpPath, $trustedPhpIniPath,
        (Join-Path $projectRoot 'artisan'),
        (Join-Path $projectRoot 'vendor/autoload.php'),
        (Join-Path $projectRoot 'bootstrap/app.php'),
        (Join-Path $projectRoot 'config/database.php')
    )

    foreach ($path in $criticalFiles) {
        if (-not (Test-Path -LiteralPath $path -PathType Leaf)) { throw 'A required protected Staging file is missing.' }
        $canonical = Assert-RestrictedAcl -Path $path
        if (-not [string]::Equals($canonical, [System.IO.Path]::GetFullPath($path), [StringComparison]::OrdinalIgnoreCase)) {
            throw 'A critical Staging path is not canonical.'
        }
        $lockedStream = Open-ReadLockedFile -Path $canonical
        [void]$readLocks.Add($lockedStream)
        $lockedFiles[$canonical] = $lockedStream
    }

    if (-not [string]::Equals(
        [System.IO.Path]::GetFullPath($PSCommandPath),
        [System.IO.Path]::GetFullPath($expectedLauncher),
        [StringComparison]::OrdinalIgnoreCase
    )) { throw 'Launcher is not running from the pinned project path.' }

    $null = Assert-RestrictedAcl -Path $bootstrapCachePath
    $null = Assert-RestrictedAcl -Path $trustedPhpIniScanPath
    if (-not (Test-Path -LiteralPath $bootstrapCachePath -PathType Container) -or
        -not (Test-Path -LiteralPath $trustedPhpIniScanPath -PathType Container)) {
        throw 'A required protected Laravel/PHP directory is missing.'
    }
    $cacheDirectoryLock = Open-ReadLockedDirectory -Path $bootstrapCachePath
    [void]$readLocks.Add($cacheDirectoryLock)
    $lockedDirectories[[System.IO.Path]::GetFullPath($bootstrapCachePath)] = $true
    $iniScanDirectoryLock = Open-ReadLockedDirectory -Path $trustedPhpIniScanPath
    [void]$readLocks.Add($iniScanDirectoryLock)
    if (Test-Path -LiteralPath $defaultConfigCachePath) {
        throw 'Default Laravel config cache exists; refusing a potentially unrelated cached connection.'
    }
    if (@(Get-ChildItem -LiteralPath $trustedPhpIniScanPath -Force).Count -ne 0) {
        throw 'PHP INI scan directory must be empty.'
    }

    $profileStream = $lockedFiles[[System.IO.Path]::GetFullPath($stagingProfilePath)]
    $manifestStream = $lockedFiles[[System.IO.Path]::GetFullPath($approvedEndpointPath)]
    $endpointSignatureStream = $lockedFiles[[System.IO.Path]::GetFullPath($approvedEndpointSignaturePath)]
    $endpointPublicKeyStream = $lockedFiles[[System.IO.Path]::GetFullPath($endpointPublicKeyPath)]
    $deploymentManifestStream = $lockedFiles[[System.IO.Path]::GetFullPath($deploymentManifestPath)]
    $deploymentSignatureStream = $lockedFiles[[System.IO.Path]::GetFullPath($deploymentSignaturePath)]
    $deploymentPublicKeyStream = $lockedFiles[[System.IO.Path]::GetFullPath($deploymentPublicKeyPath)]
    $phpIniStream = $lockedFiles[[System.IO.Path]::GetFullPath($trustedPhpIniPath)]
    if (-not $profileStream -or -not $manifestStream -or -not $endpointSignatureStream -or
        -not $endpointPublicKeyStream -or -not $deploymentManifestStream -or
        -not $deploymentSignatureStream -or -not $deploymentPublicKeyStream -or -not $phpIniStream) {
        throw 'A required protected file lock is unavailable.'
    }

    $profile = Read-StrictProfile -Stream $profileStream
    $manifest = Read-StrictEndpoint `
        -Stream $manifestStream `
        -SignatureStream $endpointSignatureStream `
        -PublicKeyStream $endpointPublicKeyStream
    $deploymentManifest = Read-StrictDeploymentManifest `
        -ManifestStream $deploymentManifestStream `
        -SignatureStream $deploymentSignatureStream `
        -PublicKeyStream $deploymentPublicKeyStream
    Assert-SafePhpIni -Stream $phpIniStream -RuntimeManifest $deploymentManifest.phpRuntime
    Assert-BootstrapCacheIntegrity -Manifest $deploymentManifest

    if ($manifest.database -cne $expectedDatabase) {
        throw 'Approved endpoint manifest is not pinned to the required Staging database.'
    }
    if ($profile['DB_DATABASE'] -cne $manifest.database -or
        $profile['DB_CONNECTION'] -ine $manifest.driver -or
        $profile['DB_HOST'] -ine $manifest.host -or
        [int]$profile['DB_PORT'] -ne $manifest.port) {
        throw 'Staging profile does not match the independently approved endpoint.'
    }
    if ($manifest.driver -notin @('mysql', 'mariadb')) { throw 'Approved endpoint driver is unsupported.' }

    $phpStream = $lockedFiles[[System.IO.Path]::GetFullPath($trustedPhpPath)]
    $phpIniStream = $lockedFiles[[System.IO.Path]::GetFullPath($trustedPhpIniPath)]
    if ((Get-LockedFileHash -Stream $phpStream) -cne $manifest.phpSha256 -or
        (Get-LockedFileHash -Stream $phpIniStream) -cne $manifest.phpIniSha256) {
        throw 'Pinned PHP executable or PHP configuration hash does not match the approved manifest.'
    }

    foreach ($tree in @(
        (Split-Path -Parent $trustedPhpPath),
        (Join-Path $projectRoot 'app'),
        (Join-Path $projectRoot 'bootstrap'),
        (Join-Path $projectRoot 'config'),
        (Join-Path $projectRoot 'vendor'),
        (Join-Path $projectRoot 'routes')
    )) { Assert-RestrictedTree -Path $tree }
    Assert-LaravelDeploymentIntegrity -Manifest $deploymentManifest
} catch {
    foreach ($stream in $readLocks) { $stream.Dispose() }
    Stop-Safely $_.Exception.Message
}

$phpPath = $trustedPhpPath
$artisanPath = Join-Path $projectRoot 'artisan'

[Console]::WriteLine('Approved target: Laravel migrate:status on the Staging profile only.')
[Console]::WriteLine("Pinned endpoint: $($manifest.driver)://$($manifest.host):$($manifest.port)/$($manifest.database)")
[Console]::WriteLine('Independently compare this endpoint and the protected deployment manifest with the approved release records before continuing.')
[Console]::WriteLine('The launcher cannot verify database-level read-only grants. Confirm the DBA-approved account before continuing.')
$confirmation = "CONNECT STAGING $($manifest.database)@$($manifest.host):$($manifest.port)"
[Console]::WriteLine("Type [$confirmation] to start the fixed migration-status command after independent endpoint/release verification.")
if ([Console]::IsInputRedirected) {
    foreach ($stream in $readLocks) { $stream.Dispose() }
    Stop-Safely 'Interactive console input is required; redirected input is refused.'
}
if ([Console]::ReadLine() -cne $confirmation) {
    foreach ($stream in $readLocks) { $stream.Dispose() }
    Stop-Safely 'Connection was not approved; no database connection was attempted.'
}

$credential = $null
$process = $null
$password = $null
$userName = $null
$startInfo = $null
$stdout = $null
$stderr = $null
$safeOutput = $null
$safeError = $null
$finalExitCode = 0

try {
    if (-not ('NikahConnect.Staging.WinCred' -as [type])) {
        Add-Type -TypeDefinition @'
using System;
using System.Runtime.InteropServices;
using System.Text;

namespace NikahConnect.Staging {
    public static class WinCred {
        [StructLayout(LayoutKind.Sequential, CharSet = CharSet.Unicode)]
        private struct NativeCredential {
            public UInt32 Flags;
            public UInt32 Type;
            public IntPtr TargetName;
            public IntPtr Comment;
            public System.Runtime.InteropServices.ComTypes.FILETIME LastWritten;
            public UInt32 CredentialBlobSize;
            public IntPtr CredentialBlob;
            public UInt32 Persist;
            public UInt32 AttributeCount;
            public IntPtr Attributes;
            public IntPtr TargetAlias;
            public IntPtr UserName;
        }

        [DllImport("advapi32.dll", EntryPoint = "CredReadW", CharSet = CharSet.Unicode, SetLastError = true)]
        private static extern bool CredRead(string target, UInt32 type, UInt32 flags, out IntPtr credential);
        [DllImport("advapi32.dll", SetLastError = false)]
        private static extern void CredFree(IntPtr credential);

        public static string[] ReadGeneric(string target) {
            IntPtr pointer;
            if (!CredRead(target, 1, 0, out pointer)) throw new InvalidOperationException("Credential Manager entry is unavailable.");
            try {
                NativeCredential credential = (NativeCredential)Marshal.PtrToStructure(pointer, typeof(NativeCredential));
                if (credential.CredentialBlob == IntPtr.Zero || credential.CredentialBlobSize == 0 ||
                    credential.CredentialBlobSize > 2560 || (credential.CredentialBlobSize % 2) != 0)
                    throw new InvalidOperationException("Credential Manager entry has an invalid secret format.");
                byte[] bytes = new byte[credential.CredentialBlobSize];
                Marshal.Copy(credential.CredentialBlob, bytes, 0, bytes.Length);
                string password = Encoding.Unicode.GetString(bytes).TrimEnd('\0');
                Array.Clear(bytes, 0, bytes.Length);
                string userName = Marshal.PtrToStringUni(credential.UserName);
                if (String.IsNullOrWhiteSpace(userName) || String.IsNullOrEmpty(password))
                    throw new InvalidOperationException("Credential Manager entry is incomplete.");
                return new string[] { userName, password };
            } finally {
                CredFree(pointer);
            }
        }
    }
}
'@ -ErrorAction Stop | Out-Null
    }

    if (Test-Path -LiteralPath $defaultConfigCachePath) {
        throw 'Laravel config cache appeared before bootstrap; refusing to continue.'
    }

    $credential = [NikahConnect.Staging.WinCred]::ReadGeneric($credentialTarget)
    $userName = $credential[0]
    $password = $credential[1]

    $startInfo = New-Object System.Diagnostics.ProcessStartInfo
    $startInfo.FileName = $phpPath
    $startInfo.Arguments = '-c "' + $trustedPhpIniPath + '" -d error_log=php://stderr -d log_errors=1 -d display_errors=0 -d enable_dl=0 "' + $artisanPath + '" migrate:status --env=staging'
    $startInfo.WorkingDirectory = $projectRoot
    $startInfo.UseShellExecute = $false
    $startInfo.CreateNoWindow = $true
    $startInfo.RedirectStandardOutput = $true
    $startInfo.RedirectStandardError = $true

    $startInfo.EnvironmentVariables.Clear()
    $windowsRoot = [Environment]::GetFolderPath([Environment+SpecialFolder]::Windows)
    if ([string]::IsNullOrWhiteSpace($windowsRoot)) { throw 'Trusted Windows system path is unavailable.' }

    $startInfo.EnvironmentVariables['SystemRoot'] = $windowsRoot
    $startInfo.EnvironmentVariables['WINDIR'] = $windowsRoot
    $startInfo.EnvironmentVariables['PATH'] = (Join-Path $windowsRoot 'System32')+';'+(Split-Path -Parent $phpPath)
    $startInfo.EnvironmentVariables['PHPRC'] = ''
    $startInfo.EnvironmentVariables['PHP_INI_SCAN_DIR'] = $trustedPhpIniScanPath

    $startInfo.EnvironmentVariables['APP_ENV'] = 'staging'
    $startInfo.EnvironmentVariables['DB_CONNECTION'] = [string]$profile['DB_CONNECTION']
    $startInfo.EnvironmentVariables['DB_HOST'] = [string]$profile['DB_HOST']
    $startInfo.EnvironmentVariables['DB_PORT'] = [string]$profile['DB_PORT']
    $startInfo.EnvironmentVariables['DB_DATABASE'] = $expectedDatabase
    $startInfo.EnvironmentVariables['DB_USERNAME'] = $userName
    $startInfo.EnvironmentVariables['DB_PASSWORD'] = $password
    $startInfo.EnvironmentVariables['DB_SOCKET'] = ''
    $startInfo.EnvironmentVariables['LOG_CHANNEL'] = 'stderr'
    $startInfo.EnvironmentVariables['LOG_STACK'] = 'stderr'
    $startInfo.EnvironmentVariables['LOG_DEPRECATIONS_CHANNEL'] = 'stderr'
    $startInfo.EnvironmentVariables['APP_DEBUG'] = 'false'

    if (Test-Path -LiteralPath $defaultConfigCachePath) {
        throw 'Laravel config cache appeared after validation; refusing to bootstrap.'
    }

    $process = New-Object System.Diagnostics.Process
    $process.StartInfo = $startInfo
    if (-not $process.Start()) { throw 'Unable to start the approved Laravel status command.' }
    # Drain both pipes asynchronously and discard all content to avoid output
    # deadlocks and prevent credentials embedded in errors/log lines escaping.
    $process.BeginOutputReadLine()
    $process.BeginErrorReadLine()
    $process.WaitForExit()

    # Child output can contain secrets in transformed or partial form. Never
    # forward it to the terminal; report only the fixed command's exit status.
    $stdout = $null
    $stderr = $null
    $finalExitCode = $process.ExitCode
    if ($finalExitCode -eq 0) {
        [Console]::WriteLine('The fixed Staging migration-status command completed successfully; child output was suppressed.')
    } else {
        [Console]::Error.WriteLine('The fixed Staging migration-status command failed; child output was suppressed.')
    }
} catch {
    [Console]::Error.WriteLine('Staging read-only launcher failed; details and credentials were suppressed.')
    $finalExitCode = 2
} finally {
    if ($process) { $process.Dispose() }
    if ($startInfo) {
        [void]$startInfo.EnvironmentVariables.Remove('DB_PASSWORD')
        [void]$startInfo.EnvironmentVariables.Remove('DB_USERNAME')
        $startInfo.EnvironmentVariables.Clear()
    }
    $password = $null
    $userName = $null
    $credential = $null
    $stdout = $null
    $stderr = $null
    $safeOutput = $null
    $safeError = $null
    $startInfo = $null
    foreach ($stream in $readLocks) { $stream.Dispose() }
    foreach ($stream in $selfIntegrityLocks) { $stream.Dispose() }
}
exit $finalExitCode
