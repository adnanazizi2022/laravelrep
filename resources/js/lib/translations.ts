export const availableLocales = ['en', 'fa', 'ps'] as const;

export type Locale = (typeof availableLocales)[number];

export type LocaleMessages = {
    common: {
        language: string;
        comingSoon: string;
        notAvailable: string;
        close: string;
        cancel: string;
        more: string;
        search: string;
        toggleSidebar: string;
        navigationMenu: string;
        breadcrumb: string;
        showPassword: string;
        hidePassword: string;
        repository: string;
        documentation: string;
        or: string;
    };
    welcome: {
        eyebrow: string;
        title: string;
        description: string;
        primaryAction: string;
        secondaryAction: string;
        secure: string;
        thoughtful: string;
        family: string;
        secureDescription: string;
        thoughtfulDescription: string;
        familyDescription: string;
    };
    auth: {
        email: string;
        password: string;
        forgotPassword: string;
        rememberMe: string;
        login: string;
        signingIn: string;
        noAccount: string;
        signUp: string;
        name: string;
        fullName: string;
        confirmPassword: string;
        createAccount: string;
        creatingAccount: string;
        haveAccount: string;
        loginTitle: string;
        loginDescription: string;
        registerTitle: string;
        registerDescription: string;
        forgotPasswordTitle: string;
        forgotPasswordDescription: string;
        resetPasswordTitle: string;
        resetPasswordDescription: string;
        resetPassword: string;
        emailPasswordResetLink: string;
        returnTo: string;
        emailVerificationTitle: string;
        emailVerificationDescription: string;
        verificationLinkSent: string;
        resendVerificationEmail: string;
        secureAreaDescription: string;
        confirmWithPasskey: string;
        confirming: string;
        orConfirmWithPassword: string;
        twoFactorTitle: string;
        recoveryCode: string;
        authenticationCode: string;
        recoveryCodeDescription: string;
        authenticationCodeDescription: string;
        loginWithAuthenticationCode: string;
        loginWithRecoveryCode: string;
        enterRecoveryCode: string;
        continue: string;
        orYouCan: string;
        signInWithPasskey: string;
        authenticating: string;
        orContinueWithEmail: string;
    };
    settings: {
        title: string;
        description: string;
        profile: string;
        security: string;
        appearance: string;
        profileDescription: string;
        email: string;
        name: string;
        fullName: string;
        unverifiedEmail: string;
        resendVerification: string;
        verificationSent: string;
        save: string;
        passwordTitle: string;
        passwordDescription: string;
        currentPassword: string;
        newPassword: string;
        confirmPassword: string;
        appearanceTitle: string;
        appearanceDescription: string;
        light: string;
        dark: string;
        system: string;
    };
    security: {
        passkeysTitle: string;
        passkeysDescription: string;
        noPasskeys: string;
        noPasskeysDescription: string;
        passkeysUnsupported: string;
        addPasskey: string;
        passkeyName: string;
        passkeyNameExample: string;
        passkeyNameHelp: string;
        registeringPasskey: string;
        registerPasskey: string;
        added: string;
        lastUsed: string;
        remove: string;
        removePasskey: string;
        removePasskeyConfirm: string;
        removePasskeyDescription: string;
        removingPasskey: string;
        twoFactorTitle: string;
        manageTwoFactorDescription: string;
        twoFactorEnabledDescription: string;
        twoFactorDisabledDescription: string;
        disableTwoFactor: string;
        enableTwoFactor: string;
        continueSetup: string;
        enableTwoFactorTitle: string;
        enableTwoFactorDescription: string;
        verifyAuthenticationCodeTitle: string;
        verifyAuthenticationCodeDescription: string;
        twoFactorEnabledTitle: string;
        twoFactorEnabledModalDescription: string;
        enterManualCode: string;
        back: string;
        confirm: string;
        recoveryCodesTitle: string;
        recoveryCodesDescription: string;
        hide: string;
        viewRecoveryCodes: string;
        regenerateCodes: string;
        recoveryCodes: string;
        loadingRecoveryCodes: string;
        recoveryCodeWarning: string;
        deleteAccount: string;
        deleteAccountDescription: string;
        warning: string;
        deleteAccountWarning: string;
        confirmDeleteAccount: string;
        confirmDeleteAccountDescription: string;
    };
    navigation: {
        brand: string;
        dashboard: string;
        profile: string;
        discovery: string;
        interests: string;
        family: string;
        messaging: string;
        identityVerification: string;
        settings: string;
    };
    dashboard: {
        intro: string;
        overview: string;
        profileCompletion: string;
        profilePending: string;
        privacyNote: string;
        nextSteps: string;
        nextStepsDescription: string;
        upcomingFeatures: string;
        upcomingFeaturesDescription: string;
        profileCreated: string;
        features: {
            discovery: string;
            interests: string;
            family: string;
        };
    };
    identityVerification: {
        title: string;
        description: string;
        privacyNotice: string;
        aiDecisionNotice: string;
        uploadDocuments: string;
        allowedFormats: string;
        maximumFileSize: string;
        documentType: string;
        tazkira: string;
        passport: string;
        nationalId: string;
        otherDocument: string;
        submitted: string;
        underReview: string;
        approved: string;
        rejected: string;
        rejectionReason: string;
        adminReview: string;
        originalDocument: string;
        noPublicIdentityData: string;
        addDocument: string;
        removeDocument: string;
        chooseFile: string;
        noFileSelected: string;
        noRequests: string;
        noRequestsDescription: string;
        requestNumber: string;
        submittedAt: string;
        documentCount: string;
        submitRequest: string;
        submittingRequest: string;
        viewRequest: string;
        analysisTitle: string;
        analysisPending: string;
        analysisProcessing: string;
        analysisCompleted: string;
        analysisFailed: string;
        analysisNotConfigured: string;
        analysisNotice: string;
        extractedText: string;
        confidence: string;
        pageCount: string;
        analysisWarnings: string;
        noExtractedText: string;
        downloadOriginal: string;
        previewDocument: string;
        humanDecision: string;
        approve: string;
        reject: string;
        submitDecision: string;
        decisionSaved: string;
        decisionLocked: string;
        approveDescription: string;
        rejectDescription: string;
    };
    admin: {
        title: string;
        description: string;
        dashboard: string;
        userManagement: string;
        identityVerifications: string;
        reportManagement: string;
        reportManagementUnavailable: string;
        logout: string;
        totalUsers: string;
        verifiedUsers: string;
        unverifiedUsers: string;
        activeUsers: string;
        suspendedUsers: string;
        admins: string;
        moderators: string;
        usersTitle: string;
        usersDescription: string;
        search: string;
        searchPlaceholder: string;
        role: string;
        allRoles: string;
        userRole: string;
        moderatorRole: string;
        adminRole: string;
        verification: string;
        allVerification: string;
        verified: string;
        unverified: string;
        accountStatus: string;
        allStatuses: string;
        active: string;
        suspended: string;
        applyFilters: string;
        clearFilters: string;
        id: string;
        name: string;
        email: string;
        gender: string;
        city: string;
        country: string;
        registered: string;
        actions: string;
        viewDetails: string;
        editUser: string;
        editUserDescription: string;
        saveChanges: string;
        editSuccess: string;
        changeRole: string;
        changeRoleConfirmation: string;
        changeRoleDescription: string;
        roleChangeReasonPlaceholder: string;
        roleChangedSuccess: string;
        emailVerificationReset: string;
        profileDetailsUnavailable: string;
        noUsers: string;
        noUsersDescription: string;
        showing: string;
        of: string;
        previous: string;
        next: string;
        backToUsers: string;
        userDetails: string;
        emailStatus: string;
        registrationDate: string;
        suspensionDate: string;
        suspensionExpiry: string;
        suspensionReason: string;
        notProvided: string;
        suspendAccount: string;
        reactivateAccount: string;
        suspendConfirmation: string;
        suspendDescription: string;
        reactivateConfirmation: string;
        reactivateDescription: string;
        reason: string;
        reasonPlaceholder: string;
        expiry: string;
        expiryHint: string;
        confirm: string;
        cancel: string;
        submitting: string;
        suspendSuccess: string;
        reactivateSuccess: string;
        actionFailed: string;
        close: string;
        female: string;
        male: string;
        otherGender: string;
    };
    discovery: {
        title: string;
        description: string;
        privacyNote: string;
        filters: string;
        minimumAge: string;
        maximumAge: string;
        country: string;
        city: string;
        education: string;
        maritalStatus: string;
        anyValue: string;
        search: string;
        searching: string;
        reset: string;
        results: string;
        resultCount: string;
        emptyTitle: string;
        emptyDescription: string;
        age: string;
        pageOf: string;
        previousPage: string;
        nextPage: string;
        sendInterest: string;
        sendingInterest: string;
        interestAlreadyExists: string;
        openConversation: string;
        openingConversation: string;
        requestPhotoAccess: string;
        requestingPhotoAccess: string;
        photoAccessPending: string;
        photoAccessApproved: string;
        photoAccessRejected: string;
        photoAccessRevoked: string;
        photoAccessDescription: string;
        viewFullScreen: string;
    };
    interests: {
        title: string;
        description: string;
        sent: string;
        received: string;
        emptySentTitle: string;
        emptySentDescription: string;
        emptyReceivedTitle: string;
        emptyReceivedDescription: string;
        pending: string;
        accepted: string;
        rejected: string;
        withdrawn: string;
        accept: string;
        accepting: string;
        reject: string;
        rejecting: string;
        withdraw: string;
        withdrawing: string;
        requestedAt: string;
        noProfileName: string;
    };
    family: {
        title: string;
        description: string;
        privacyNote: string;
        emailDeliveryNote: string;
        inviteTitle: string;
        inviteDescription: string;
        email: string;
        relationship: string;
        parent: string;
        sibling: string;
        other: string;
        permission: string;
        permissionDescription: string;
        send: string;
        sending: string;
        sent: string;
        received: string;
        emptySentTitle: string;
        emptySentDescription: string;
        emptyReceivedTitle: string;
        emptyReceivedDescription: string;
        pending: string;
        accepted: string;
        rejected: string;
        revoked: string;
        accept: string;
        accepting: string;
        reject: string;
        rejecting: string;
        revoke: string;
        revoking: string;
        leave: string;
        leaving: string;
        viewLimitedProfile: string;
        limitedProfileTitle: string;
        fullName: string;
        gender: string;
        age: string;
        country: string;
        city: string;
        education: string;
        back: string;
        previousPage: string;
        nextPage: string;
        female: string;
        male: string;
        profileUnavailable: string;
    };
    messaging: {
        title: string;
        description: string;
        emptyTitle: string;
        emptyDescription: string;
        noPreview: string;
        loading: string;
        loadError: string;
        retry: string;
        unread: string;
        archived: string;
        open: string;
        back: string;
        composerLabel: string;
        placeholder: string;
        send: string;
        sending: string;
        messageTooLong: string;
        sendFailed: string;
        loadOlder: string;
        loadingOlder: string;
        pollingError: string;
        messageSent: string;
        messageRead: string;
        typing: string;
        typingError: string;
        reactionPicker: string;
        addReaction: string;
        removeReaction: string;
        reactionError: string;
        archive: string;
        restore: string;
        archiveActionLabel: string;
        restoreActionLabel: string;
        confirmArchive: string;
        confirmRestore: string;
        block: string;
        unblock: string;
        blockActionLabel: string;
        unblockActionLabel: string;
        confirmBlock: string;
        confirmUnblock: string;
        blockedNote: string;
        report: string;
        reportTitle: string;
        reportReason: string;
        reportDetails: string;
        submitReport: string;
        submittingReport: string;
        cancel: string;
        reportSuccess: string;
        reportError: string;
        actions: string;
        reasonRequired: string;
    };
    notifications: {
        title: string;
        bell: string;
        unreadCount: string;
        newMessage: string;
        markAllRead: string;
        empty: string;
        loading: string;
        error: string;
        retry: string;
    };
    profile: {
        createTitle: string;
        editTitle: string;
        showTitle: string;
        description: string;
        privacyNote: string;
        fullName: string;
        gender: string;
        dateOfBirth: string;
        country: string;
        city: string;
        education: string;
        occupation: string;
        maritalStatus: string;
        bio: string;
        optional: string;
        selectOption: string;
        female: string;
        male: string;
        other: string;
        neverMarried: string;
        divorced: string;
        widowed: string;
        save: string;
        saving: string;
        edit: string;
        completion: string;
        minimumAge: string;
        photosTitle: string;
        photosDescription: string;
        managePhotos: string;
        uploadPhoto: string;
        uploadingPhoto: string;
        choosePhoto: string;
        photoLimit: string;
        primaryPhoto: string;
        setPrimary: string;
        removePhoto: string;
        confirmRemove: string;
        noPhotos: string;
        accessRequests: string;
        noAccessRequests: string;
        requestFrom: string;
        approve: string;
        reject: string;
        revoke: string;
        notEligible: string;
        eligibleOnly: string;
        settingPrimary: string;
        removingPhoto: string;
        approvingRequest: string;
        rejectingRequest: string;
        revokingAccess: string;
    };
};

export const translations = {
    en: {
        common: {
            language: 'Language',
            comingSoon: 'Coming soon',
            notAvailable: 'Not available yet',
            close: 'Close',
            cancel: 'Cancel',
            more: 'More',
            search: 'Search',
            toggleSidebar: 'Toggle sidebar',
            navigationMenu: 'Navigation menu',
            breadcrumb: 'Breadcrumb',
            showPassword: 'Show password',
            hidePassword: 'Hide password',
            repository: 'Repository',
            documentation: 'Documentation',
            or: 'Or,',
        },
        welcome: {
            eyebrow: 'A more thoughtful way to meet',
            title: 'Build a life together, with intention.',
            description:
                'A private, respectful space to explore meaningful connections and take each step at your own pace.',
            primaryAction: 'Create your account',
            secondaryAction: 'Sign in',
            secure: 'Privacy, by design',
            thoughtful: 'Meaningful introductions',
            family: 'Family, when you choose',
            secureDescription:
                'Your personal details stay private and are shared with care.',
            thoughtfulDescription:
                'Start with values, compatibility, and a clear intention.',
            familyDescription:
                'Invite a trusted family member with explicit, limited access.',
        },
        auth: {
            email: 'Email address',
            password: 'Password',
            forgotPassword: 'Forgot your password?',
            rememberMe: 'Remember me',
            login: 'Log in',
            signingIn: 'Signing in...',
            noAccount: "Don't have an account?",
            signUp: 'Sign up',
            name: 'Name',
            fullName: 'Full name',
            confirmPassword: 'Confirm password',
            createAccount: 'Create account',
            creatingAccount: 'Creating account...',
            haveAccount: 'Already have an account?',
            loginTitle: 'Log in to your account',
            loginDescription: 'Enter your email and password below to log in',
            registerTitle: 'Create an account',
            registerDescription:
                'Enter your details below to create your account',
            forgotPasswordTitle: 'Forgot password',
            forgotPasswordDescription:
                'Enter your email to receive a password reset link',
            resetPasswordTitle: 'Reset password',
            resetPasswordDescription: 'Please enter your new password below',
            resetPassword: 'Reset password',
            emailPasswordResetLink: 'Email password reset link',
            returnTo: 'return to',
            emailVerificationTitle: 'Email verification',
            emailVerificationDescription:
                'Please verify your email address by clicking on the link we just emailed to you.',
            verificationLinkSent:
                'A new verification link has been sent to the email address you provided during registration.',
            resendVerificationEmail: 'Resend verification email',
            secureAreaDescription:
                'This is a secure area of the application. Please confirm your password before continuing.',
            confirmWithPasskey: 'Confirm with passkey',
            confirming: 'Confirming...',
            orConfirmWithPassword: 'Or confirm with password',
            twoFactorTitle: 'Two-factor authentication',
            recoveryCode: 'Recovery code',
            authenticationCode: 'Authentication code',
            recoveryCodeDescription:
                'Please confirm access to your account by entering one of your emergency recovery codes.',
            authenticationCodeDescription:
                'Enter the authentication code provided by your authenticator application.',
            loginWithAuthenticationCode: 'login using an authentication code',
            loginWithRecoveryCode: 'login using a recovery code',
            enterRecoveryCode: 'Enter recovery code',
            continue: 'Continue',
            orYouCan: 'or you can',
            signInWithPasskey: 'Sign in with a passkey',
            authenticating: 'Authenticating...',
            orContinueWithEmail: 'Or continue with email',
        },
        settings: {
            title: 'Settings',
            description: 'Manage your profile and account settings',
            profile: 'Profile',
            security: 'Security',
            appearance: 'Appearance',
            profileDescription: 'Update your name and email address',
            email: 'Email address',
            name: 'Name',
            fullName: 'Full name',
            unverifiedEmail: 'Your email address is unverified.',
            resendVerification: 'Click here to re-send the verification email.',
            verificationSent:
                'A new verification link has been sent to your email address.',
            save: 'Save',
            passwordTitle: 'Update password',
            passwordDescription:
                'Ensure your account is using a long, random password to stay secure',
            currentPassword: 'Current password',
            newPassword: 'New password',
            confirmPassword: 'Confirm password',
            appearanceTitle: 'Appearance settings',
            appearanceDescription:
                'Update the appearance settings for your account',
            light: 'Light',
            dark: 'Dark',
            system: 'System',
        },
        security: {
            passkeysTitle: 'Passkeys',
            passkeysDescription:
                'Manage your passkeys for passwordless sign-in',
            noPasskeys: 'No passkeys yet',
            noPasskeysDescription:
                'Add a passkey to sign in without a password',
            passkeysUnsupported: 'Passkeys are not supported in this browser.',
            addPasskey: 'Add passkey',
            passkeyName: 'Passkey name',
            passkeyNameExample: 'e.g., MacBook Pro, iPhone',
            passkeyNameHelp: 'A name helps you identify this passkey later.',
            registeringPasskey: 'Registering...',
            registerPasskey: 'Register passkey',
            added: 'Added',
            lastUsed: 'Last used',
            remove: 'Remove',
            removePasskey: 'Remove passkey',
            removePasskeyConfirm: 'Remove passkey',
            removePasskeyDescription:
                'Are you sure you want to remove the "{name}" passkey? You will no longer be able to use it to sign in.',
            removingPasskey: 'Removing...',
            twoFactorTitle: 'Two-factor authentication',
            manageTwoFactorDescription:
                'Manage your two-factor authentication settings',
            twoFactorEnabledDescription:
                'You will be prompted for a secure, random pin during login, which you can retrieve from the TOTP-supported application on your phone.',
            twoFactorDisabledDescription:
                'When you enable two-factor authentication, you will be prompted for a secure pin during login. This pin can be retrieved from a TOTP-supported application on your phone.',
            disableTwoFactor: 'Disable 2FA',
            enableTwoFactor: 'Enable 2FA',
            continueSetup: 'Continue setup',
            enableTwoFactorTitle: 'Enable two-factor authentication',
            enableTwoFactorDescription:
                'To finish enabling two-factor authentication, scan the QR code or enter the setup key in your authenticator app.',
            verifyAuthenticationCodeTitle: 'Verify authentication code',
            verifyAuthenticationCodeDescription:
                'Enter the 6-digit code from your authenticator app.',
            twoFactorEnabledTitle: 'Two-factor authentication enabled',
            twoFactorEnabledModalDescription:
                'Two-factor authentication is now enabled. Scan the QR code or enter the setup key in your authenticator app.',
            enterManualCode: 'Or, enter the code manually',
            back: 'Back',
            confirm: 'Confirm',
            recoveryCodesTitle: '2FA recovery codes',
            recoveryCodesDescription:
                'Recovery codes let you regain access if you lose your 2FA device. Store them in a secure password manager.',
            hide: 'Hide',
            viewRecoveryCodes: 'View recovery codes',
            regenerateCodes: 'Regenerate codes',
            recoveryCodes: 'Recovery codes',
            loadingRecoveryCodes: 'Loading recovery codes',
            recoveryCodeWarning:
                'Each recovery code can be used once to access your account and will be removed after use. If you need more, click Regenerate codes above.',
            deleteAccount: 'Delete account',
            deleteAccountDescription:
                'Delete your account and all of its resources',
            warning: 'Warning',
            deleteAccountWarning:
                'Please proceed with caution, this cannot be undone.',
            confirmDeleteAccount:
                'Are you sure you want to delete your account?',
            confirmDeleteAccountDescription:
                'Once your account is deleted, all of its resources and data will also be permanently deleted. Please enter your password to confirm you would like to permanently delete your account.',
        },
        navigation: {
            brand: 'NikahConnect',
            dashboard: 'Dashboard',
            profile: 'My Profile',
            discovery: 'Discover Matches',
            interests: 'Interests',
            family: 'Family Participation',
            messaging: 'Messages',
            identityVerification: 'Identity verification',
            settings: 'Settings',
        },
        dashboard: {
            intro: 'A thoughtful, private space to begin your journey.',
            overview: 'Your overview',
            profileCompletion: 'Profile completion',
            profilePending: 'Create your private profile to get started.',
            privacyNote:
                'Your private profile information is not shown on this dashboard.',
            nextSteps: 'A foundation for what comes next',
            nextStepsDescription:
                'Your account is ready. More ways to build your NikahConnect experience are on the way.',
            upcomingFeatures: 'Explore member features',
            upcomingFeaturesDescription:
                'Discovery is available now. Other areas will open as the platform grows.',
            profileCreated:
                'Your profile is ready. You can review or update it at any time.',
            features: {
                discovery: 'Browse member profiles and search by key details.',
                interests:
                    'Send and manage private marriage-interest requests.',
                family: 'Invite a trusted family member with explicit, limited access.',
            },
        },
        identityVerification: {
            title: 'Identity verification',
            description: 'Submit identity documents for private Admin review.',
            privacyNotice:
                'Documents are stored privately and are not shown on your profile or in Discovery.',
            aiDecisionNotice:
                'Automated analysis, if introduced later, will not approve or reject requests. An Admin makes every final decision.',
            uploadDocuments: 'Upload identity documents',
            allowedFormats: 'Accepted formats: JPEG, PNG, or PDF.',
            maximumFileSize: 'Maximum file size: 5 MB per file.',
            documentType: 'Document type',
            tazkira: 'Afghan Tazkira',
            passport: 'Passport',
            nationalId: 'National identity document',
            otherDocument: 'Other identity document',
            submitted: 'Submitted',
            underReview: 'Under review',
            approved: 'Approved',
            rejected: 'Rejected',
            rejectionReason: 'Reason for rejection',
            adminReview: 'Admin review',
            originalDocument: 'Original document',
            noPublicIdentityData:
                'Identity document details are private and are never shown in public profiles or Discovery.',
            addDocument: 'Add another document',
            removeDocument: 'Remove document',
            chooseFile: 'Choose a file',
            noFileSelected: 'No file selected',
            noRequests: 'No verification requests yet',
            noRequestsDescription:
                'Submit a document when you are ready for a private Admin review.',
            requestNumber: 'Request',
            submittedAt: 'Submitted',
            documentCount: 'Documents',
            submitRequest: 'Submit for review',
            submittingRequest: 'Submitting documents...',
            viewRequest: 'View request',
            analysisTitle: 'OCR assistance',
            analysisPending: 'Queued',
            analysisProcessing: 'Processing',
            analysisCompleted: 'Ready for review',
            analysisFailed: 'Unavailable',
            analysisNotConfigured: 'Local OCR is not configured.',
            analysisNotice:
                'OCR only extracts text to assist the human review. It does not verify identity or make an approval decision.',
            extractedText: 'Extracted text',
            confidence: 'OCR confidence',
            pageCount: 'Pages processed',
            analysisWarnings: 'Review notes',
            noExtractedText: 'No readable text was extracted.',
            downloadOriginal: 'Download original',
            previewDocument: 'Document preview',
            humanDecision: 'Human decision',
            approve: 'Approve',
            reject: 'Reject',
            submitDecision: 'Record decision',
            decisionSaved: 'Decision recorded',
            decisionLocked: 'A final decision has already been recorded.',
            approveDescription:
                'Confirm that the original document has been reviewed.',
            rejectDescription:
                'Provide a reason that will be shared with the member.',
        },
        admin: {
            title: 'Admin dashboard',
            description: 'Manage accounts and review platform activity.',
            dashboard: 'Dashboard',
            userManagement: 'User management',
            identityVerifications: 'Identity review',
            reportManagement: 'Report management',
            reportManagementUnavailable: 'Moderator-only access',
            logout: 'Log out',
            totalUsers: 'Total users',
            verifiedUsers: 'Email verified',
            unverifiedUsers: 'Email unverified',
            activeUsers: 'Active accounts',
            suspendedUsers: 'Currently suspended',
            admins: 'Administrators',
            moderators: 'Moderators',
            usersTitle: 'User management',
            usersDescription: 'Search and review account details and status.',
            search: 'Search',
            searchPlaceholder: 'Name or email',
            role: 'Role',
            allRoles: 'All roles',
            userRole: 'User',
            moderatorRole: 'Moderator',
            adminRole: 'Admin',
            verification: 'Email verification',
            allVerification: 'All verification states',
            verified: 'Verified',
            unverified: 'Unverified',
            accountStatus: 'Account status',
            allStatuses: 'All statuses',
            active: 'Active',
            suspended: 'Suspended',
            applyFilters: 'Apply filters',
            clearFilters: 'Clear filters',
            id: 'ID',
            name: 'Name',
            email: 'Email',
            gender: 'Gender',
            city: 'City',
            country: 'Country',
            registered: 'Registered',
            actions: 'Actions',
            viewDetails: 'View details',
            editUser: 'Edit user',
            editUserDescription: 'Update approved account and profile details.',
            saveChanges: 'Save changes',
            editSuccess: 'User details were updated.',
            changeRole: 'Change role',
            changeRoleConfirmation: 'Confirm role change',
            changeRoleDescription:
                'Changing a role immediately changes the account’s permissions.',
            roleChangeReasonPlaceholder:
                'Enter the reason for changing this role',
            roleChangedSuccess: 'The user role was changed.',
            emailVerificationReset:
                'Changing the email address resets verification and sends a new verification email.',
            profileDetailsUnavailable:
                'This account has no profile; profile details cannot be edited.',
            noUsers: 'No users found',
            noUsersDescription: 'Try adjusting your search or filters.',
            showing: 'Showing',
            of: 'of',
            previous: 'Previous',
            next: 'Next',
            backToUsers: 'Back to users',
            userDetails: 'User details',
            emailStatus: 'Email status',
            registrationDate: 'Registration date',
            suspensionDate: 'Suspension date',
            suspensionExpiry: 'Suspension expiry',
            suspensionReason: 'Suspension reason',
            notProvided: 'Not provided',
            suspendAccount: 'Suspend account',
            reactivateAccount: 'Reactivate account',
            suspendConfirmation: 'Confirm account suspension',
            suspendDescription:
                'The user will lose access while the suspension is active.',
            reactivateConfirmation: 'Confirm account reactivation',
            reactivateDescription: 'This will restore the account’s access.',
            reason: 'Reason',
            reasonPlaceholder: 'Enter the administrative reason',
            expiry: 'Expires at',
            expiryHint: 'Leave blank for an indefinite suspension.',
            confirm: 'Confirm',
            cancel: 'Cancel',
            submitting: 'Submitting…',
            suspendSuccess: 'The account has been suspended.',
            reactivateSuccess: 'The account has been reactivated.',
            actionFailed:
                'The action could not be completed. Please try again.',
            close: 'Close',
            female: 'Female',
            male: 'Male',
            otherGender: 'Other',
        },
        profile: {
            createTitle: 'Create your profile',
            editTitle: 'Edit your profile',
            showTitle: 'My profile',
            description:
                'Share only the information you are comfortable providing.',
            privacyNote:
                'Your full profile is private. Verified members can see limited details in Discovery; visibility controls are not yet available.',
            fullName: 'Full name',
            gender: 'Gender',
            dateOfBirth: 'Date of birth',
            country: 'Country',
            city: 'Province or city',
            education: 'Education',
            occupation: 'Occupation',
            maritalStatus: 'Current marital status',
            bio: 'About me',
            optional: 'Optional',
            selectOption: 'Select an option',
            female: 'Female',
            male: 'Male',
            other: 'Other',
            neverMarried: 'Never married',
            divorced: 'Divorced',
            widowed: 'Widowed',
            save: 'Save profile',
            saving: 'Saving...',
            edit: 'Edit profile',
            completion: 'Profile completion',
            minimumAge: 'You must meet the configured minimum marriage age.',
            photosTitle: 'Profile photos',
            photosDescription:
                'Choose the photos you share and manage access requests with care.',
            managePhotos: 'Manage photos',
            uploadPhoto: 'Add a photo',
            uploadingPhoto: 'Uploading...',
            choosePhoto: 'Choose a photo to upload',
            photoLimit: 'You can add up to {count} photos.',
            primaryPhoto: 'Primary photo',
            setPrimary: 'Make primary',
            removePhoto: 'Remove photo',
            confirmRemove: 'Remove this photo from your profile?',
            noPhotos: 'No photos added yet.',
            accessRequests: 'Photo access requests',
            noAccessRequests: 'There are no photo access requests.',
            requestFrom: 'Request from {name}',
            approve: 'Approve',
            reject: 'Decline',
            revoke: 'Revoke access',
            notEligible: 'Complete your profile before managing photos.',
            eligibleOnly:
                'Only eligible profiles can add photos or manage photo requests.',
            settingPrimary: 'Updating...',
            removingPhoto: 'Removing...',
            approvingRequest: 'Approving...',
            rejectingRequest: 'Declining...',
            revokingAccess: 'Revoking...',
        },
        discovery: {
            title: 'Discover members',
            description:
                'Search verified member profiles using the filters below.',
            privacyNote:
                'Discovery shows only limited profile details to verified members. This release has no profile visibility or consent setting.',
            filters: 'Search filters',
            minimumAge: 'Minimum age',
            maximumAge: 'Maximum age',
            country: 'Country',
            city: 'Province or city',
            education: 'Education',
            maritalStatus: 'Marital status',
            anyValue: 'Any',
            search: 'Search',
            searching: 'Searching...',
            reset: 'Reset filters',
            results: 'Member profiles',
            resultCount: '{count} profiles found',
            emptyTitle: 'No profiles found',
            emptyDescription:
                'Try changing or clearing your filters to see more profiles.',
            age: 'Age: {age}',
            pageOf: 'Page {current} of {total}',
            previousPage: 'Previous page',
            nextPage: 'Next page',
            sendInterest: 'Send interest',
            sendingInterest: 'Sending...',
            interestAlreadyExists:
                'This member has sent you an interest request. Review it in your incoming interests.',
            openConversation: 'Open conversation',
            openingConversation: 'Opening...',
            requestPhotoAccess: 'Request photo access',
            requestingPhotoAccess: 'Requesting...',
            photoAccessPending: 'Request pending',
            photoAccessApproved: 'Access approved',
            photoAccessRejected: 'Request declined',
            photoAccessRevoked: 'Access revoked',
            photoAccessDescription:
                'Photos are shared only after the member approves your request.',
            viewFullScreen: 'View full screen',
        },
        interests: {
            title: 'Marriage interests',
            description:
                'Manage the private interest requests you have sent and received.',
            sent: 'Sent requests',
            received: 'Received requests',
            emptySentTitle: 'No sent requests',
            emptySentDescription:
                'When you send an interest request, it will appear here.',
            emptyReceivedTitle: 'No received requests',
            emptyReceivedDescription:
                'Interest requests sent to you will appear here.',
            pending: 'Pending',
            accepted: 'Accepted',
            rejected: 'Rejected',
            withdrawn: 'Withdrawn',
            accept: 'Accept',
            accepting: 'Accepting...',
            reject: 'Reject',
            rejecting: 'Rejecting...',
            withdraw: 'Withdraw',
            withdrawing: 'Withdrawing...',
            requestedAt: 'Requested on {date}',
            noProfileName: 'Profile unavailable',
        },
        family: {
            title: 'Family participation',
            description:
                'Invite a trusted family member to participate with limited, explicit permission.',
            privacyNote:
                'An invitation grants no access until the invited person accepts. They cannot edit your profile or view your interests, account settings, or contact details.',
            emailDeliveryNote:
                'Invitations are not emailed. The person must sign in with this verified email address to view and respond to the invitation.',
            inviteTitle: 'Invite a family member',
            inviteDescription:
                'Only a verified account using the entered email can accept this invitation.',
            email: 'Invitee email address',
            relationship: 'Relationship',
            parent: 'Parent',
            sibling: 'Sibling',
            other: 'Other',
            permission: 'Allow viewing limited profile information',
            permissionDescription:
                'If accepted, the member can view your name, gender, age, country, city, and education only.',
            send: 'Send invitation',
            sending: 'Sending...',
            sent: 'Invitations sent',
            received: 'Invitations received',
            emptySentTitle: 'No sent invitations',
            emptySentDescription:
                'Invitations you create will be listed here. Invitee email addresses are not displayed.',
            emptyReceivedTitle: 'No received invitations',
            emptyReceivedDescription:
                'Invitations addressed to your verified email will appear here.',
            pending: 'Pending',
            accepted: 'Accepted',
            rejected: 'Rejected',
            revoked: 'Revoked',
            accept: 'Accept',
            accepting: 'Accepting...',
            reject: 'Reject',
            rejecting: 'Rejecting...',
            revoke: 'Revoke access',
            revoking: 'Revoking...',
            leave: 'Stop participating',
            leaving: 'Leaving...',
            viewLimitedProfile: 'View limited profile',
            limitedProfileTitle: 'Limited profile information',
            fullName: 'Name',
            gender: 'Gender',
            age: 'Age',
            country: 'Country',
            city: 'City',
            education: 'Education',
            back: 'Back to family participation',
            previousPage: 'Previous page',
            nextPage: 'Next page',
            female: 'Female',
            male: 'Male',
            profileUnavailable: 'Not provided',
        },
        messaging: {
            title: 'Messages',
            description:
                'Private conversations with members you are eligible to message.',
            emptyTitle: 'No conversations yet',
            emptyDescription:
                'Conversations become available after an accepted interest.',
            noPreview: 'No messages yet',
            loading: 'Loading messages...',
            loadError: 'Messages could not be loaded.',
            retry: 'Try again',
            unread: 'Unread',
            archived: 'Archived',
            open: 'Open conversation',
            back: 'Back to messages',
            composerLabel: 'Write a message',
            placeholder: 'Type a message...',
            send: 'Send',
            sending: 'Sending...',
            messageTooLong: 'Messages can contain up to 2,000 characters.',
            sendFailed: 'Your message could not be sent. Please try again.',
            loadOlder: 'Load older messages',
            loadingOlder: 'Loading older messages...',
            pollingError:
                'New messages could not be checked. Retrying shortly.',
            messageSent: 'Sent',
            messageRead: 'Read',
            typing: 'Typing...',
            typingError: 'Typing status could not be updated.',
            reactionPicker: 'Message reactions',
            addReaction: 'Add reaction',
            removeReaction: 'Remove reaction',
            reactionError:
                'Your reaction could not be updated. Please try again.',
            archive: 'Archive',
            restore: 'Restore',
            archiveActionLabel: 'Archive conversation',
            restoreActionLabel: 'Restore conversation',
            confirmArchive: 'Archive this conversation for your account?',
            confirmRestore: 'Restore this conversation to your list?',
            block: 'Block member',
            unblock: 'Unblock member',
            blockActionLabel: 'Block member',
            unblockActionLabel: 'Unblock member',
            confirmBlock:
                'Block this member? You will not be able to send messages while either account blocks the other.',
            confirmUnblock: 'Unblock this member?',
            blockedNote:
                'You have blocked this member. Messaging stays unavailable until the block is removed and no reverse block exists.',
            report: 'Report',
            reportTitle: 'Report this member',
            reportReason: 'Reason',
            reportDetails: 'Additional details (optional)',
            submitReport: 'Submit report',
            submittingReport: 'Submitting...',
            cancel: 'Cancel',
            reportSuccess: 'Your report was submitted.',
            reportError: 'The report could not be submitted. Please try again.',
            actions: 'Conversation actions',
            reasonRequired: 'Enter a reason for the report.',
        },
        notifications: {
            title: 'Notifications',
            bell: 'Open notifications',
            unreadCount: '{count} unread notifications',
            newMessage: 'You have received a new message.',
            markAllRead: 'Mark all as read',
            empty: 'You are all caught up.',
            loading: 'Loading notifications...',
            error: 'Notifications could not be loaded or updated.',
            retry: 'Try again',
        },
    },
    fa: {
        common: {
            language: 'زبان',
            comingSoon: 'به‌زودی',
            notAvailable: 'هنوز در دسترس نیست',
            close: 'بستن',
            cancel: 'لغو',
            more: 'بیشتر',
            search: 'جستجو',
            toggleSidebar: 'باز و بسته کردن نوار کناری',
            navigationMenu: 'منوی پیمایش',
            breadcrumb: 'مسیر راهبری',
            showPassword: 'نمایش گذرواژه',
            hidePassword: 'پنهان کردن گذرواژه',
            repository: 'مخزن کد',
            documentation: 'مستندات',
            or: 'یا',
        },
        welcome: {
            eyebrow: 'راهی سنجیده‌تر برای آشنایی',
            title: 'با نیت روشن، زندگی مشترک بسازید.',
            description:
                'فضایی خصوصی و محترمانه برای یافتن پیوندی معنادار و پیش‌رفتن با آرامش در هر گام.',
            primaryAction: 'ایجاد حساب',
            secondaryAction: 'ورود',
            secure: 'حریم خصوصی از آغاز',
            thoughtful: 'آشنایی‌های معنادار',
            family: 'خانواده، به انتخاب شما',
            secureDescription:
                'جزئیات شخصی شما خصوصی می‌ماند و با دقت به اشتراک گذاشته می‌شود.',
            thoughtfulDescription: 'با ارزش‌ها، سازگاری و نیت روشن آغاز کنید.',
            familyDescription:
                'یکی از اعضای مورد اعتماد خانواده را با دسترسی محدود دعوت کنید.',
        },
        auth: {
            email: 'نشانی ایمیل',
            password: 'گذرواژه',
            forgotPassword: 'گذرواژه را فراموش کرده‌اید؟',
            rememberMe: 'مرا به خاطر بسپار',
            login: 'ورود',
            signingIn: 'در حال ورود...',
            noAccount: 'حساب ندارید؟',
            signUp: 'ثبت‌نام',
            name: 'نام',
            fullName: 'نام کامل',
            confirmPassword: 'تأیید گذرواژه',
            createAccount: 'ایجاد حساب',
            creatingAccount: 'در حال ایجاد حساب...',
            haveAccount: 'از قبل حساب دارید؟',
            loginTitle: 'ورود به حساب',
            loginDescription: 'برای ورود، ایمیل و گذرواژهٔ خود را وارد کنید',
            registerTitle: 'ایجاد حساب',
            registerDescription: 'برای ساخت حساب، اطلاعات خود را وارد کنید',
            forgotPasswordTitle: 'فراموشی گذرواژه',
            forgotPasswordDescription:
                'برای دریافت پیوند بازنشانی گذرواژه، ایمیل خود را وارد کنید',
            resetPasswordTitle: 'بازنشانی گذرواژه',
            resetPasswordDescription: 'لطفاً گذرواژهٔ تازهٔ خود را وارد کنید',
            resetPassword: 'بازنشانی گذرواژه',
            emailPasswordResetLink: 'ارسال پیوند بازنشانی گذرواژه',
            returnTo: 'بازگشت به',
            emailVerificationTitle: 'تأیید ایمیل',
            emailVerificationDescription:
                'لطفاً با کلیک روی پیوندی که برایتان ایمیل کردیم، نشانی ایمیل خود را تأیید کنید.',
            verificationLinkSent:
                'پیوند تازهٔ تأیید به نشانی ایمیلی که هنگام ثبت‌نام ارائه کردید فرستاده شد.',
            resendVerificationEmail: 'ارسال دوبارهٔ ایمیل تأیید',
            secureAreaDescription:
                'این بخش امن برنامه است. برای ادامه، گذرواژهٔ خود را تأیید کنید.',
            confirmWithPasskey: 'تأیید با کلید عبور',
            confirming: 'در حال تأیید...',
            orConfirmWithPassword: 'یا با گذرواژه تأیید کنید',
            twoFactorTitle: 'احراز هویت دومرحله‌ای',
            recoveryCode: 'کد بازیابی',
            authenticationCode: 'کد احراز هویت',
            recoveryCodeDescription:
                'برای تأیید دسترسی به حساب، یکی از کدهای بازیابی اضطراری خود را وارد کنید.',
            authenticationCodeDescription:
                'کد احراز هویت ارائه‌شده توسط برنامهٔ احراز هویت خود را وارد کنید.',
            loginWithAuthenticationCode: 'ورود با کد احراز هویت',
            loginWithRecoveryCode: 'ورود با کد بازیابی',
            enterRecoveryCode: 'کد بازیابی را وارد کنید',
            continue: 'ادامه',
            orYouCan: 'یا می‌توانید',
            signInWithPasskey: 'ورود با کلید عبور',
            authenticating: 'در حال احراز هویت...',
            orContinueWithEmail: 'یا با ایمیل ادامه دهید',
        },
        settings: {
            title: 'تنظیمات',
            description: 'پروفایل و تنظیمات حساب خود را مدیریت کنید',
            profile: 'پروفایل',
            security: 'امنیت',
            appearance: 'نمایش',
            profileDescription: 'نام و نشانی ایمیل خود را به‌روز کنید',
            email: 'نشانی ایمیل',
            name: 'نام',
            fullName: 'نام کامل',
            unverifiedEmail: 'نشانی ایمیل شما تأیید نشده است.',
            resendVerification:
                'برای فرستادن دوبارهٔ ایمیل تأیید اینجا کلیک کنید.',
            verificationSent: 'پیوند تأیید تازه به ایمیل شما فرستاده شد.',
            save: 'ذخیره',
            passwordTitle: 'به‌روزرسانی گذرواژه',
            passwordDescription:
                'برای امنیت حساب از گذرواژه‌ای بلند و تصادفی استفاده کنید',
            currentPassword: 'گذرواژهٔ کنونی',
            newPassword: 'گذرواژهٔ تازه',
            confirmPassword: 'تأیید گذرواژه',
            appearanceTitle: 'تنظیمات نمایش',
            appearanceDescription: 'تنظیمات نمایش حساب خود را به‌روز کنید',
            light: 'روشن',
            dark: 'تیره',
            system: 'سیستم',
        },
        security: {
            passkeysTitle: 'کلیدهای عبور',
            passkeysDescription: 'مدیریت کلیدهای عبور برای ورود بدون گذرواژه',
            noPasskeys: 'هنوز کلید عبوری ندارید',
            noPasskeysDescription:
                'برای ورود بدون گذرواژه، یک کلید عبور اضافه کنید',
            passkeysUnsupported: 'این مرورگر از کلیدهای عبور پشتیبانی نمی‌کند.',
            addPasskey: 'افزودن کلید عبور',
            passkeyName: 'نام کلید عبور',
            passkeyNameExample: 'مثلاً، MacBook Pro یا iPhone',
            passkeyNameHelp:
                'نام‌گذاری به شما کمک می‌کند بعداً این کلید عبور را شناسایی کنید.',
            registeringPasskey: 'در حال ثبت...',
            registerPasskey: 'ثبت کلید عبور',
            added: 'افزوده شد',
            lastUsed: 'آخرین استفاده',
            remove: 'حذف',
            removePasskey: 'حذف کلید عبور',
            removePasskeyConfirm: 'حذف کلید عبور',
            removePasskeyDescription:
                'آیا مطمئن هستید که می‌خواهید کلید عبور «{name}» را حذف کنید؟ پس از آن دیگر نمی‌توانید برای ورود از آن استفاده کنید.',
            removingPasskey: 'در حال حذف...',
            twoFactorTitle: 'احراز هویت دومرحله‌ای',
            manageTwoFactorDescription: 'مدیریت تنظیمات احراز هویت دومرحله‌ای',
            twoFactorEnabledDescription:
                'هنگام ورود، از شما یک پین امن و تصادفی خواسته می‌شود که می‌توانید آن را در برنامهٔ سازگار با TOTP در تلفن خود پیدا کنید.',
            twoFactorDisabledDescription:
                'با فعال‌کردن احراز هویت دومرحله‌ای، هنگام ورود یک پین امن از شما خواسته می‌شود. این پین در برنامهٔ سازگار با TOTP در تلفن شما در دسترس است.',
            disableTwoFactor: 'غیرفعال‌کردن احراز هویت دومرحله‌ای',
            enableTwoFactor: 'فعال‌کردن احراز هویت دومرحله‌ای',
            continueSetup: 'ادامهٔ راه‌اندازی',
            enableTwoFactorTitle: 'فعال‌کردن احراز هویت دومرحله‌ای',
            enableTwoFactorDescription:
                'برای تکمیل فعال‌سازی، کد QR را اسکن کنید یا کلید راه‌اندازی را در برنامهٔ احراز هویت خود وارد کنید.',
            verifyAuthenticationCodeTitle: 'تأیید کد احراز هویت',
            verifyAuthenticationCodeDescription:
                'کد ۶ رقمی برنامهٔ احراز هویت خود را وارد کنید.',
            twoFactorEnabledTitle: 'احراز هویت دومرحله‌ای فعال شد',
            twoFactorEnabledModalDescription:
                'احراز هویت دومرحله‌ای اکنون فعال است. کد QR را اسکن کنید یا کلید راه‌اندازی را در برنامهٔ احراز هویت خود وارد کنید.',
            enterManualCode: 'یا کد را دستی وارد کنید',
            back: 'بازگشت',
            confirm: 'تأیید',
            recoveryCodesTitle: 'کدهای بازیابی احراز هویت دومرحله‌ای',
            recoveryCodesDescription:
                'اگر دستگاه احراز هویت دومرحله‌ای خود را گم کنید، کدهای بازیابی به شما کمک می‌کنند دوباره به حساب دسترسی پیدا کنید. آن‌ها را در یک مدیر گذرواژهٔ امن نگه دارید.',
            hide: 'پنهان‌کردن',
            viewRecoveryCodes: 'دیدن کدهای بازیابی',
            regenerateCodes: 'ساخت دوبارهٔ کدها',
            recoveryCodes: 'کدهای بازیابی',
            loadingRecoveryCodes: 'در حال بارگیری کدهای بازیابی',
            recoveryCodeWarning:
                'هر کد بازیابی فقط یک‌بار برای دسترسی به حساب قابل استفاده است و پس از استفاده حذف می‌شود. برای دریافت کدهای بیشتر، روی «ساخت دوبارهٔ کدها» در بالا کلیک کنید.',
            deleteAccount: 'حذف حساب',
            deleteAccountDescription: 'حساب و همهٔ منابع آن را حذف کنید',
            warning: 'هشدار',
            deleteAccountWarning:
                'لطفاً با احتیاط ادامه دهید؛ این کار قابل بازگشت نیست.',
            confirmDeleteAccount:
                'آیا مطمئن هستید که می‌خواهید حساب خود را حذف کنید؟',
            confirmDeleteAccountDescription:
                'پس از حذف حساب، همهٔ منابع و داده‌های آن نیز برای همیشه حذف می‌شوند. برای تأیید حذف دائمی حساب، گذرواژهٔ خود را وارد کنید.',
        },
        navigation: {
            brand: 'نکاح کانکت',
            dashboard: 'داشبورد',
            profile: 'پروفایل من',
            discovery: 'جستجوی گزینه‌های مناسب',
            interests: 'علاقه‌مندی‌ها',
            family: 'مشارکت خانواده',
            messaging: 'پیام‌ها',
            identityVerification: 'تأیید هویت',
            settings: 'تنظیمات',
        },
        dashboard: {
            intro: 'فضایی خصوصی و سنجیده برای آغاز مسیر شما.',
            overview: 'نمای کلی',
            profileCompletion: 'تکمیل پروفایل',
            profilePending: 'برای آغاز، پروفایل خصوصی خود را ایجاد کنید.',
            privacyNote:
                'اطلاعات خصوصی پروفایل شما در این داشبورد نمایش داده نمی‌شود.',
            nextSteps: 'آماده‌سازی برای مراحل بعدی',
            nextStepsDescription:
                'حساب شما آماده است. امکانات بیشتری برای تجربه نکاح کانکت در راه است.',
            upcomingFeatures: 'بخش‌های پلتفرم',
            upcomingFeaturesDescription:
                'جستجوی اعضا اکنون فعال است. بخش‌های دیگر با گسترش پلتفرم در دسترس قرار می‌گیرند.',
            profileCreated:
                'پروفایل شما آماده است. هر زمان می‌توانید آن را ببینید یا اصلاح کنید.',
            features: {
                discovery:
                    'پروفایل اعضا را ببینید و بر اساس جزئیات جستجو کنید.',
                interests:
                    'درخواست‌های خصوصی علاقه به ازدواج را بفرستید و مدیریت کنید.',
                family: 'یکی از اعضای مورد اعتماد خانواده را با دسترسی محدود و روشن دعوت کنید.',
            },
        },
        identityVerification: {
            title: 'تأیید هویت',
            description: 'اسناد هویتی را برای بررسی خصوصی مدیر ارسال کنید.',
            privacyNotice:
                'اسناد به‌صورت خصوصی ذخیره می‌شوند و در پروفایل یا بخش جستجو نمایش داده نمی‌شوند.',
            aiDecisionNotice:
                'تحلیل خودکار، اگر در آینده اضافه شود، درخواست‌ها را تأیید یا رد نمی‌کند. تصمیم نهایی همیشه با مدیر است.',
            uploadDocuments: 'بارگذاری اسناد هویتی',
            allowedFormats: 'قالب‌های مجاز: JPEG، PNG یا PDF.',
            maximumFileSize: 'حداکثر حجم هر فایل: ۵ مگابایت.',
            documentType: 'نوع سند',
            tazkira: 'تذکرهٔ افغانستان',
            passport: 'گذرنامه',
            nationalId: 'سند هویت ملی',
            otherDocument: 'سند هویتی دیگر',
            submitted: 'ارسال‌شده',
            underReview: 'در حال بررسی',
            approved: 'تأییدشده',
            rejected: 'ردشده',
            rejectionReason: 'دلیل رد',
            adminReview: 'بررسی مدیر',
            originalDocument: 'سند اصلی',
            noPublicIdentityData:
                'جزئیات سند هویتی خصوصی است و هرگز در پروفایل عمومی یا بخش جستجو نمایش داده نمی‌شود.',
            addDocument: 'افزودن سند دیگر',
            removeDocument: 'حذف سند',
            chooseFile: 'انتخاب فایل',
            noFileSelected: 'فایلی انتخاب نشده است',
            noRequests: 'هنوز درخواست تأیید هویت ندارید',
            noRequestsDescription:
                'هر زمان آماده بودید، سند را برای بررسی خصوصی مدیر ارسال کنید.',
            requestNumber: 'درخواست',
            submittedAt: 'زمان ارسال',
            documentCount: 'اسناد',
            submitRequest: 'ارسال برای بررسی',
            submittingRequest: 'در حال ارسال اسناد...',
            viewRequest: 'مشاهدهٔ درخواست',
            analysisTitle: 'کمک OCR',
            analysisPending: 'در صف',
            analysisProcessing: 'در حال پردازش',
            analysisCompleted: 'آمادهٔ بررسی',
            analysisFailed: 'در دسترس نیست',
            analysisNotConfigured: 'سرویس محلی OCR پیکربندی نشده است.',
            analysisNotice:
                'OCR فقط برای کمک به بررسی انسانی متن را استخراج می‌کند. این سرویس هویت را تأیید نمی‌کند و تصمیم پذیرش نمی‌گیرد.',
            extractedText: 'متن استخراج‌شده',
            confidence: 'دقت OCR',
            pageCount: 'صفحات پردازش‌شده',
            analysisWarnings: 'یادداشت‌های بررسی',
            noExtractedText: 'متن خوانایی استخراج نشد.',
            downloadOriginal: 'دریافت سند اصلی',
            previewDocument: 'پیش‌نمایش سند',
            humanDecision: 'تصمیم انسانی',
            approve: 'تأیید',
            reject: 'رد',
            submitDecision: 'ثبت تصمیم',
            decisionSaved: 'تصمیم ثبت شد',
            decisionLocked: 'تصمیم نهایی قبلاً ثبت شده است.',
            approveDescription: 'تأیید کنید که سند اصلی را بررسی کرده‌اید.',
            rejectDescription:
                'دلیلی بنویسید که با عضو به اشتراک گذاشته خواهد شد.',
        },
        admin: {
            title: 'داشبورد مدیریت',
            description: 'حساب‌ها را مدیریت و فعالیت پلتفرم را بررسی کنید.',
            dashboard: 'داشبورد',
            userManagement: 'مدیریت کاربران',
            identityVerifications: 'بررسی هویت',
            reportManagement: 'مدیریت گزارش‌ها',
            reportManagementUnavailable: 'دسترسی ویژهٔ ناظران',
            logout: 'خروج',
            totalUsers: 'مجموع کاربران',
            verifiedUsers: 'ایمیل تأییدشده',
            unverifiedUsers: 'ایمیل تأییدنشده',
            activeUsers: 'حساب‌های فعال',
            suspendedUsers: 'حساب‌های تعلیق‌شده',
            admins: 'مدیران',
            moderators: 'ناظران',
            usersTitle: 'مدیریت کاربران',
            usersDescription: 'جزئیات و وضعیت حساب‌ها را جستجو و بررسی کنید.',
            search: 'جستجو',
            searchPlaceholder: 'نام یا ایمیل',
            role: 'نقش',
            allRoles: 'همهٔ نقش‌ها',
            userRole: 'کاربر',
            moderatorRole: 'ناظر',
            adminRole: 'مدیر',
            verification: 'تأیید ایمیل',
            allVerification: 'همهٔ وضعیت‌های تأیید',
            verified: 'تأییدشده',
            unverified: 'تأییدنشده',
            accountStatus: 'وضعیت حساب',
            allStatuses: 'همهٔ وضعیت‌ها',
            active: 'فعال',
            suspended: 'تعلیق‌شده',
            applyFilters: 'اعمال فیلترها',
            clearFilters: 'پاک‌کردن فیلترها',
            id: 'شناسه',
            name: 'نام',
            email: 'ایمیل',
            gender: 'جنسیت',
            city: 'شهر',
            country: 'کشور',
            registered: 'ثبت‌نام',
            actions: 'عملیات',
            viewDetails: 'دیدن جزئیات',
            editUser: 'ویرایش کاربر',
            editUserDescription: 'اطلاعات مجاز حساب و پروفایل را تغییر دهید.',
            saveChanges: 'ذخیره تغییرات',
            editSuccess: 'اطلاعات کاربر به‌روز شد.',
            changeRole: 'تغییر نقش',
            changeRoleConfirmation: 'تأیید تغییر نقش',
            changeRoleDescription:
                'تغییر نقش، مجوزهای حساب را فوراً تغییر می‌دهد.',
            roleChangeReasonPlaceholder: 'دلیل تغییر این نقش را وارد کنید',
            roleChangedSuccess: 'نقش کاربر تغییر کرد.',
            emailVerificationReset:
                'با تغییر ایمیل، تأیید آن بازنشانی و ایمیل تأیید تازه فرستاده می‌شود.',
            profileDetailsUnavailable:
                'این حساب پروفایل ندارد؛ جزئیات پروفایل قابل ویرایش نیست.',
            noUsers: 'کاربری پیدا نشد',
            noUsersDescription: 'جستجو یا فیلترها را تغییر دهید.',
            showing: 'نمایش',
            of: 'از',
            previous: 'قبلی',
            next: 'بعدی',
            backToUsers: 'بازگشت به کاربران',
            userDetails: 'جزئیات کاربر',
            emailStatus: 'وضعیت ایمیل',
            registrationDate: 'تاریخ ثبت‌نام',
            suspensionDate: 'تاریخ تعلیق',
            suspensionExpiry: 'پایان تعلیق',
            suspensionReason: 'دلیل تعلیق',
            notProvided: 'ارائه نشده',
            suspendAccount: 'تعلیق حساب',
            reactivateAccount: 'فعال‌سازی دوبارهٔ حساب',
            suspendConfirmation: 'تأیید تعلیق حساب',
            suspendDescription:
                'کاربر تا زمان اعتبار تعلیق به حساب دسترسی نخواهد داشت.',
            reactivateConfirmation: 'تأیید فعال‌سازی دوبارهٔ حساب',
            reactivateDescription: 'دسترسی این حساب دوباره برقرار می‌شود.',
            reason: 'دلیل',
            reasonPlaceholder: 'دلیل اقدام مدیریتی را وارد کنید',
            expiry: 'زمان پایان',
            expiryHint: 'برای تعلیق نامحدود خالی بگذارید.',
            confirm: 'تأیید',
            cancel: 'لغو',
            submitting: 'در حال ثبت…',
            suspendSuccess: 'حساب تعلیق شد.',
            reactivateSuccess: 'حساب دوباره فعال شد.',
            actionFailed: 'اقدام انجام نشد. دوباره تلاش کنید.',
            close: 'بستن',
            female: 'زن',
            male: 'مرد',
            otherGender: 'دیگر',
        },
        profile: {
            createTitle: 'ایجاد پروفایل',
            editTitle: 'ویرایش پروفایل',
            showTitle: 'پروفایل من',
            description: 'فقط اطلاعاتی را شریک سازید که با ارائه آن راحت هستید.',
            privacyNote:
                'پروفایل کامل شما خصوصی است. اعضای تأییدشده جزئیات محدودی را در جستجو می‌بینند؛ تنظیمات نمایش هنوز موجود نیست.',
            fullName: 'نام کامل',
            gender: 'جنسیت',
            dateOfBirth: 'تاریخ تولد',
            country: 'کشور',
            city: 'ولایت یا شهر',
            education: 'تحصیلات',
            occupation: 'وظیفه یا مسلک',
            maritalStatus: 'وضعیت فعلی ازدواج',
            bio: 'دربارهٔ من',
            optional: 'اختیاری',
            selectOption: 'یک گزینه انتخاب کنید',
            female: 'زن',
            male: 'مرد',
            other: 'دیگر',
            neverMarried: 'هرگز ازدواج نکرده',
            divorced: 'طلاق‌گرفته',
            widowed: 'بیوه',
            save: 'ذخیره پروفایل',
            saving: 'در حال ذخیره...',
            edit: 'ویرایش پروفایل',
            completion: 'تکمیل پروفایل',
            minimumAge:
                'سن شما باید به حداقل سن قانونی تنظیم‌شده برای ازدواج رسیده باشد.',
            photosTitle: 'عکس‌های پروفایل',
            photosDescription:
                'عکس‌هایی را که به اشتراک می‌گذارید انتخاب کنید و درخواست‌های دسترسی را مدیریت کنید.',
            managePhotos: 'مدیریت عکس‌ها',
            uploadPhoto: 'افزودن عکس',
            uploadingPhoto: 'در حال بارگذاری...',
            choosePhoto: 'یک عکس برای بارگذاری انتخاب کنید',
            photoLimit: 'می‌توانید حداکثر {count} عکس اضافه کنید.',
            primaryPhoto: 'عکس اصلی',
            setPrimary: 'انتخاب به‌عنوان عکس اصلی',
            removePhoto: 'حذف عکس',
            confirmRemove: 'این عکس از پروفایل شما حذف شود؟',
            noPhotos: 'هنوز عکسی اضافه نشده است.',
            accessRequests: 'درخواست‌های دسترسی به عکس',
            noAccessRequests: 'درخواستی برای دسترسی به عکس وجود ندارد.',
            requestFrom: 'درخواست از {name}',
            approve: 'پذیرفتن',
            reject: 'ردکردن',
            revoke: 'لغو دسترسی',
            notEligible: 'پیش از مدیریت عکس‌ها پروفایل خود را تکمیل کنید.',
            eligibleOnly:
                'فقط پروفایل‌های واجد شرایط می‌توانند عکس اضافه کنند یا درخواست‌های عکس را مدیریت کنند.',
            settingPrimary: 'در حال به‌روزرسانی...',
            removingPhoto: 'در حال حذف...',
            approvingRequest: 'در حال پذیرفتن...',
            rejectingRequest: 'در حال ردکردن...',
            revokingAccess: 'در حال لغو...',
        },
        discovery: {
            title: 'جستجوی اعضا',
            description:
                'پروفایل اعضای تأییدشده را با فیلترهای زیر جستجو کنید.',
            privacyNote:
                'جستجو فقط جزئیات محدودی از پروفایل را برای اعضای تأییدشده نشان می‌دهد. در این نسخه تنظیم نمایش یا رضایت وجود ندارد.',
            filters: 'فیلترهای جستجو',
            minimumAge: 'حداقل سن',
            maximumAge: 'حداکثر سن',
            country: 'کشور',
            city: 'ولایت یا شهر',
            education: 'تحصیلات',
            maritalStatus: 'وضعیت ازدواج',
            anyValue: 'همه',
            search: 'جستجو',
            searching: 'در حال جستجو...',
            reset: 'پاک‌کردن فیلترها',
            results: 'پروفایل اعضا',
            resultCount: 'تعداد پروفایل‌ها: {count}',
            emptyTitle: 'پروفایلی پیدا نشد',
            emptyDescription:
                'فیلترها را تغییر دهید یا پاک کنید تا پروفایل‌های بیشتری ببینید.',
            age: 'سن: {age}',
            pageOf: 'صفحه {current} از {total}',
            previousPage: 'صفحه قبلی',
            nextPage: 'صفحه بعدی',
            sendInterest: 'ارسال درخواست علاقه',
            sendingInterest: 'در حال ارسال...',
            interestAlreadyExists:
                'این عضو برای شما درخواست علاقه فرستاده است. آن را در درخواست‌های دریافتی ببینید.',
            openConversation: 'بازکردن گفتگو',
            openingConversation: 'در حال بازکردن...',
            requestPhotoAccess: 'درخواست دسترسی به عکس',
            requestingPhotoAccess: 'در حال درخواست...',
            photoAccessPending: 'درخواست در انتظار',
            photoAccessApproved: 'دسترسی پذیرفته شد',
            photoAccessRejected: 'درخواست رد شد',
            photoAccessRevoked: 'دسترسی لغو شد',
            photoAccessDescription:
                'عکس‌ها فقط پس از تأیید عضو به اشتراک گذاشته می‌شوند.',
            viewFullScreen: 'نمایش تمام‌صفحه',
        },
        interests: {
            title: 'درخواست‌های علاقه',
            description:
                'درخواست‌های خصوصی علاقه‌ای را که فرستاده یا دریافت کرده‌اید مدیریت کنید.',
            sent: 'درخواست‌های فرستاده‌شده',
            received: 'درخواست‌های دریافت‌شده',
            emptySentTitle: 'درخواستی نفرستاده‌اید',
            emptySentDescription:
                'درخواست‌هایی که می‌فرستید در اینجا نمایش داده می‌شوند.',
            emptyReceivedTitle: 'درخواستی دریافت نشده است',
            emptyReceivedDescription:
                'درخواست‌هایی که برای شما فرستاده شوند در اینجا نمایش داده می‌شوند.',
            pending: 'در انتظار',
            accepted: 'پذیرفته‌شده',
            rejected: 'ردشده',
            withdrawn: 'پس‌گرفته‌شده',
            accept: 'پذیرفتن',
            accepting: 'در حال پذیرفتن...',
            reject: 'ردکردن',
            rejecting: 'در حال ردکردن...',
            withdraw: 'پس‌گرفتن',
            withdrawing: 'در حال پس‌گرفتن...',
            requestedAt: 'تاریخ درخواست: {date}',
            noProfileName: 'پروفایل در دسترس نیست',
        },
        family: {
            title: 'مشارکت خانواده',
            description:
                'یکی از اعضای مورد اعتماد خانواده را با اجازهٔ محدود و روشن دعوت کنید.',
            privacyNote:
                'دعوت تا زمان پذیرفتن هیچ دسترسی نمی‌دهد. دعوت‌شده نمی‌تواند پروفایل شما را ویرایش کند یا درخواست‌های علاقه، تنظیمات حساب یا اطلاعات تماس را ببیند.',
            emailDeliveryNote:
                'دعوت‌نامه‌ها ایمیل نمی‌شوند. شخص باید با همین نشانی ایمیل تأییدشده وارد شود تا دعوت‌نامه را ببیند و پاسخ دهد.',
            inviteTitle: 'دعوت از عضو خانواده',
            inviteDescription:
                'فقط دارندهٔ حساب تأییدشده با ایمیل واردشده می‌تواند دعوت را بپذیرد.',
            email: 'نشانی ایمیل دعوت‌شونده',
            relationship: 'نسبت',
            parent: 'پدر یا مادر',
            sibling: 'خواهر یا برادر',
            other: 'دیگر',
            permission: 'اجازهٔ دیدن اطلاعات محدود پروفایل',
            permissionDescription:
                'در صورت پذیرفتن، عضو فقط نام، جنسیت، سن، کشور، شهر و تحصیلات شما را می‌بیند.',
            send: 'فرستادن دعوت',
            sending: 'در حال فرستادن...',
            sent: 'دعوت‌های فرستاده‌شده',
            received: 'دعوت‌های دریافت‌شده',
            emptySentTitle: 'دعوتی نفرستاده‌اید',
            emptySentDescription:
                'دعوت‌هایی که ایجاد می‌کنید اینجا نمایش داده می‌شوند. نشانی ایمیل دعوت‌شونده نشان داده نمی‌شود.',
            emptyReceivedTitle: 'دعوتی دریافت نشده است',
            emptyReceivedDescription:
                'دعوت‌هایی که به ایمیل تأییدشدهٔ شما فرستاده شوند اینجا نمایش داده می‌شوند.',
            pending: 'در انتظار',
            accepted: 'پذیرفته‌شده',
            rejected: 'ردشده',
            revoked: 'لغوشده',
            accept: 'پذیرفتن',
            accepting: 'در حال پذیرفتن...',
            reject: 'ردکردن',
            rejecting: 'در حال ردکردن...',
            revoke: 'لغو دسترسی',
            revoking: 'در حال لغو...',
            leave: 'پایان مشارکت',
            leaving: 'در حال پایان...',
            viewLimitedProfile: 'دیدن پروفایل محدود',
            limitedProfileTitle: 'اطلاعات محدود پروفایل',
            fullName: 'نام',
            gender: 'جنسیت',
            age: 'سن',
            country: 'کشور',
            city: 'شهر',
            education: 'تحصیلات',
            back: 'بازگشت به مشارکت خانواده',
            previousPage: 'صفحه قبلی',
            nextPage: 'صفحه بعدی',
            female: 'زن',
            male: 'مرد',
            profileUnavailable: 'ارائه نشده',
        },
        messaging: {
            title: 'پیام‌ها',
            description:
                'گفتگوهای خصوصی با اعضایی که امکان پیام‌دادن به آن‌ها را دارید.',
            emptyTitle: 'هنوز گفتگویی ندارید',
            emptyDescription:
                'پس از پذیرفته‌شدن یک درخواست علاقه، گفتگو در دسترس می‌شود.',
            noPreview: 'هنوز پیامی نیست',
            loading: 'پیام‌ها در حال بارگذاری است...',
            loadError: 'بارگذاری پیام‌ها انجام نشد.',
            retry: 'تلاش دوباره',
            unread: 'خوانده‌نشده',
            archived: 'بایگانی‌شده',
            open: 'بازکردن گفتگو',
            back: 'بازگشت به پیام‌ها',
            composerLabel: 'پیام بنویسید',
            placeholder: 'پیام خود را بنویسید...',
            send: 'ارسال',
            sending: 'در حال ارسال...',
            messageTooLong: 'پیام حداکثر می‌تواند ۲٬۰۰۰ نویسه باشد.',
            sendFailed: 'پیام ارسال نشد. لطفاً دوباره تلاش کنید.',
            loadOlder: 'بارگذاری پیام‌های قدیمی‌تر',
            loadingOlder: 'پیام‌های قدیمی‌تر در حال بارگذاری است...',
            pollingError:
                'بررسی پیام‌های جدید انجام نشد؛ به‌زودی دوباره تلاش می‌کنیم.',
            messageSent: 'ارسال‌شده',
            messageRead: 'خوانده‌شده',
            typing: 'در حال نوشتن...',
            typingError: 'وضعیت نوشتن به‌روز نشد.',
            reactionPicker: 'واکنش‌های پیام',
            addReaction: 'افزودن واکنش',
            removeReaction: 'حذف واکنش',
            reactionError: 'واکنش شما به‌روز نشد. لطفاً دوباره تلاش کنید.',
            archive: 'بایگانی',
            restore: 'بازگرداندن',
            archiveActionLabel: 'بایگانی گفتگو',
            restoreActionLabel: 'بازگرداندن گفتگو',
            confirmArchive: 'این گفتگو برای حساب شما بایگانی شود؟',
            confirmRestore: 'این گفتگو به فهرست شما بازگردانده شود؟',
            block: 'مسدودکردن عضو',
            unblock: 'رفع مسدودیت عضو',
            blockActionLabel: 'مسدودکردن عضو',
            unblockActionLabel: 'رفع مسدودیت عضو',
            confirmBlock:
                'این عضو مسدود شود؟ تا زمانی که یکی از دو حساب دیگری را مسدود کرده باشد، امکان ارسال پیام نیست.',
            confirmUnblock: 'مسدودیت این عضو برداشته شود؟',
            blockedNote:
                'شما این عضو را مسدود کرده‌اید. تا رفع مسدودیت و نبود مسدودیت معکوس، پیام‌رسانی ممکن نیست.',
            report: 'گزارش',
            reportTitle: 'گزارش این عضو',
            reportReason: 'دلیل',
            reportDetails: 'جزئیات بیشتر (اختیاری)',
            submitReport: 'ارسال گزارش',
            submittingReport: 'در حال ارسال...',
            cancel: 'لغو',
            reportSuccess: 'گزارش شما ثبت شد.',
            reportError: 'گزارش ارسال نشد. لطفاً دوباره تلاش کنید.',
            actions: 'اقدام‌های گفتگو',
            reasonRequired: 'دلیل گزارش را وارد کنید.',
        },
        notifications: {
            title: 'اعلان‌ها',
            bell: 'بازکردن اعلان‌ها',
            unreadCount: '{count} اعلان خوانده‌نشده',
            newMessage: 'یک پیام جدید دریافت کرده‌اید.',
            markAllRead: 'همه را خوانده‌شده علامت بزن',
            empty: 'اعلان تازه‌ای ندارید.',
            loading: 'اعلان‌ها در حال بارگذاری است...',
            error: 'بارگذاری یا به‌روزرسانی اعلان‌ها انجام نشد.',
            retry: 'تلاش دوباره',
        },
    },
    ps: {
        common: {
            language: 'ژبه',
            comingSoon: 'ژر راځي',
            notAvailable: 'تر اوسه نشته',
            close: 'تړل',
            cancel: 'لغوه کول',
            more: 'نور',
            search: 'لټون',
            toggleSidebar: 'د غاړې مېنو پرانیستل او تړل',
            navigationMenu: 'د تګلارې مېنو',
            breadcrumb: 'د مخ لار',
            showPassword: 'پټ نوم ښکاره کول',
            hidePassword: 'پټ نوم پټول',
            repository: 'د کوډ زېرمتون',
            documentation: 'لارښود',
            or: 'یا',
        },
        welcome: {
            eyebrow: 'د پېژندګلوۍ یوه سنجول شوې لار',
            title: 'په روښانه نیت ګډ ژوند جوړ کړئ.',
            description:
                'د مانا لرونکو اړیکو لپاره یو خصوصي او درناوی‌لرونکی ځای، چې هر ګام په خپل وخت واخلئ.',
            primaryAction: 'خپل حساب جوړ کړئ',
            secondaryAction: 'ننوتل',
            secure: 'محرمیت له پیله',
            thoughtful: 'مانا لرونکې پېژندګلوي',
            family: 'کورنۍ، ستاسو په خوښه',
            secureDescription:
                'ستاسو شخصي معلومات محرم پاتې کېږي او په پاملرنې شریکېږي.',
            thoughtfulDescription:
                'له ارزښتونو، جوړښت او روښانه نیت څخه پیل وکړئ.',
            familyDescription:
                'د کورنۍ یو باوري غړی په څرګند او محدود لاسرسي راوبلئ.',
        },
        auth: {
            email: 'برېښنالیک',
            password: 'پټ نوم',
            forgotPassword: 'پټ نوم مو هېر شوی؟',
            rememberMe: 'ما په یاد وساته',
            login: 'ننوتل',
            signingIn: 'ننوتل کېږي...',
            noAccount: 'حساب نه لرئ؟',
            signUp: 'نوم‌لیکنه',
            name: 'نوم',
            fullName: 'بشپړ نوم',
            confirmPassword: 'پټ نوم تایید کړئ',
            createAccount: 'حساب جوړ کړئ',
            creatingAccount: 'حساب جوړېږي...',
            haveAccount: 'له مخکې حساب لرئ؟',
            loginTitle: 'خپل حساب ته ننوځئ',
            loginDescription: 'د ننوتلو لپاره خپل برېښنالیک او پټ نوم ولیکئ',
            registerTitle: 'حساب جوړ کړئ',
            registerDescription: 'د حساب جوړولو لپاره خپل معلومات ولیکئ',
            forgotPasswordTitle: 'پټ نوم هېر شوی',
            forgotPasswordDescription:
                'د پټ نوم د بیا ټاکلو د لینک لپاره خپل برېښنالیک ولیکئ',
            resetPasswordTitle: 'پټ نوم بیا وټاکئ',
            resetPasswordDescription: 'مهرباني وکړئ خپل نوی پټ نوم ولیکئ',
            resetPassword: 'پټ نوم بیا وټاکئ',
            emailPasswordResetLink: 'د پټ نوم د بیا ټاکلو لینک ولېږئ',
            returnTo: 'بېرته ورشئ',
            emailVerificationTitle: 'د برېښنالیک تایید',
            emailVerificationDescription:
                'مهرباني وکړئ د هغه لینک په کېکاږلو خپل برېښنالیک تایید کړئ چې درته مو لېږلی دی.',
            verificationLinkSent:
                'د تایید نوی لینک هغه برېښنالیک ته ولېږل شو چې د نوم‌لیکنې پر مهال مو ورکړی و.',
            resendVerificationEmail: 'د تایید برېښنالیک بیا ولېږئ',
            secureAreaDescription:
                'دا د اپلېکېشن خوندي برخه ده. د دوام لپاره خپل پټ نوم تایید کړئ.',
            confirmWithPasskey: 'د پاس‌کي په وسیله تایید',
            confirming: 'تایید کېږي...',
            orConfirmWithPassword: 'یا د پټ نوم په وسیله تایید کړئ',
            twoFactorTitle: 'دوه‌پړاوه پېژندنه',
            recoveryCode: 'د بېرته ترلاسه کولو کوډ',
            authenticationCode: 'د پېژندنې کوډ',
            recoveryCodeDescription:
                'حساب ته د لاسرسي د تایید لپاره د بېړني بېرته ترلاسه کولو یو کوډ ولیکئ.',
            authenticationCodeDescription:
                'د خپل پېژندنې اپلېکېشن له خوا درکړل شوی کوډ ولیکئ.',
            loginWithAuthenticationCode: 'د پېژندنې کوډ په وسیله ننوتل',
            loginWithRecoveryCode: 'د بېرته ترلاسه کولو کوډ په وسیله ننوتل',
            enterRecoveryCode: 'د بېرته ترلاسه کولو کوډ ولیکئ',
            continue: 'دوام',
            orYouCan: 'یا دا کار کولی شئ',
            signInWithPasskey: 'د پاس‌کي په وسیله ننوتل',
            authenticating: 'پېژندنه کېږي...',
            orContinueWithEmail: 'یا د برېښنالیک له لارې دوام ورکړئ',
        },
        settings: {
            title: 'امستنې',
            description: 'خپل پروفایل او د حساب امستنې سمبال کړئ',
            profile: 'پروفایل',
            security: 'امنیت',
            appearance: 'بڼه',
            profileDescription: 'خپل نوم او برېښنالیک تازه کړئ',
            email: 'برېښنالیک',
            name: 'نوم',
            fullName: 'بشپړ نوم',
            unverifiedEmail: 'ستاسو برېښنالیک تایید شوی نه دی.',
            resendVerification:
                'د تایید برېښنالیک د بیا لېږلو لپاره دلته کلیک کړئ.',
            verificationSent: 'ستاسو برېښنالیک ته د تایید نوې اړیکه ولېږل شوه.',
            save: 'خوندي کول',
            passwordTitle: 'پټ نوم تازه کړئ',
            passwordDescription:
                'د حساب د خوندي ساتلو لپاره اوږد او تصادفي پټ نوم وکاروئ',
            currentPassword: 'اوسنی پټ نوم',
            newPassword: 'نوی پټ نوم',
            confirmPassword: 'پټ نوم تایید کړئ',
            appearanceTitle: 'د بڼې امستنې',
            appearanceDescription: 'د خپل حساب د بڼې امستنې تازه کړئ',
            light: 'روښانه',
            dark: 'تیاره',
            system: 'سیسټم',
        },
        security: {
            passkeysTitle: 'پاس‌کي‌ګانې',
            passkeysDescription:
                'له پټ نوم پرته د ننوتلو لپاره خپلې پاس‌کي‌ګانې سمبالې کړئ',
            noPasskeys: 'تر اوسه پاس‌کي نشته',
            noPasskeysDescription:
                'له پټ نوم پرته د ننوتلو لپاره پاس‌کي ورزیاته کړئ',
            passkeysUnsupported: 'دا لټونګر د پاس‌کي ملاتړ نه کوي.',
            addPasskey: 'پاس‌کي ورزیاته کړئ',
            passkeyName: 'د پاس‌کي نوم',
            passkeyNameExample: 'لکه MacBook Pro یا iPhone',
            passkeyNameHelp: 'نوم درسره مرسته کوي چې وروسته دا پاس‌کي وپېژنئ.',
            registeringPasskey: 'ثبت کېږي...',
            registerPasskey: 'پاس‌کي ثبت کړئ',
            added: 'زیاته شوه',
            lastUsed: 'وروستی ځل کارول شوې',
            remove: 'لرې کول',
            removePasskey: 'پاس‌کي لرې کړئ',
            removePasskeyConfirm: 'پاس‌کي لرې کړئ',
            removePasskeyDescription:
                'ډاډه یاست چې د «{name}» پاس‌کي لرې کول غواړئ؟ له دې وروسته به د ننوتلو لپاره ترې کار وانه‌خلئ.',
            removingPasskey: 'لرې کېږي...',
            twoFactorTitle: 'دوه‌پړاوه پېژندنه',
            manageTwoFactorDescription: 'د دوه‌پړاوه پېژندنې امستنې سمبالې کړئ',
            twoFactorEnabledDescription:
                'د ننوتلو پر مهال به له تاسو څخه یو خوندي او تصادفي پېن وغوښتل شي. دا پېن په خپل ټیلیفون کې د TOTP ملاتړ لرونکي اپلېکېشن کې موندلی شئ.',
            twoFactorDisabledDescription:
                'کله چې دوه‌پړاوه پېژندنه فعاله کړئ، د ننوتلو پر مهال به خوندي پېن درڅخه وغوښتل شي. دا پېن په خپل ټیلیفون کې د TOTP ملاتړ لرونکي اپلېکېشن کې موندلی شئ.',
            disableTwoFactor: 'دوه‌پړاوه پېژندنه بنده کړئ',
            enableTwoFactor: 'دوه‌پړاوه پېژندنه فعاله کړئ',
            continueSetup: 'د جوړولو بهیر ته دوام ورکړئ',
            enableTwoFactorTitle: 'دوه‌پړاوه پېژندنه فعاله کړئ',
            enableTwoFactorDescription:
                'د فعالولو د بشپړولو لپاره QR کوډ ولولئ یا د پېژندنې په اپلېکېشن کې د جوړولو کیلي ولیکئ.',
            verifyAuthenticationCodeTitle: 'د پېژندنې کوډ تایید کړئ',
            verifyAuthenticationCodeDescription:
                'د خپل پېژندنې له اپلېکېشن څخه شپږ عددي کوډ ولیکئ.',
            twoFactorEnabledTitle: 'دوه‌پړاوه پېژندنه فعاله شوه',
            twoFactorEnabledModalDescription:
                'دوه‌پړاوه پېژندنه اوس فعاله ده. QR کوډ ولولئ یا د پېژندنې په اپلېکېشن کې د جوړولو کیلي ولیکئ.',
            enterManualCode: 'یا کوډ په لاس ولیکئ',
            back: 'شاته',
            confirm: 'تایید',
            recoveryCodesTitle: 'د دوه‌پړاوه پېژندنې د بېرته ترلاسه کولو کوډونه',
            recoveryCodesDescription:
                'که د دوه‌پړاوه پېژندنې وسیله مو ورکه شي، د بېرته ترلاسه کولو کوډونه به بېرته حساب ته د ننوتلو مرسته وکړي. په خوندي پټ نوم‌سمبالوونکي کې یې وساتئ.',
            hide: 'پټول',
            viewRecoveryCodes: 'د بېرته ترلاسه کولو کوډونه وګورئ',
            regenerateCodes: 'کوډونه بیا جوړ کړئ',
            recoveryCodes: 'د بېرته ترلاسه کولو کوډونه',
            loadingRecoveryCodes: 'د بېرته ترلاسه کولو کوډونه بارېږي',
            recoveryCodeWarning:
                'هر کوډ یوازې یو ځل د حساب ته د ننوتلو لپاره کارېږي او له کارولو وروسته لرې کېږي. د نورو کوډونو لپاره پورته «کوډونه بیا جوړ کړئ» کېکاږئ.',
            deleteAccount: 'حساب ړنګ کړئ',
            deleteAccountDescription: 'خپل حساب او ټولې سرچینې یې ړنګې کړئ',
            warning: 'خبرداری',
            deleteAccountWarning:
                'مهرباني وکړئ په احتیاط سره دوام ورکړئ؛ دا کار بېرته نه راګرځي.',
            confirmDeleteAccount: 'ډاډه یاست چې خپل حساب ړنګول غواړئ؟',
            confirmDeleteAccountDescription:
                'کله چې حساب مو ړنګ شي، ټولې سرچینې او معلومات به یې هم د تل لپاره ړنګ شي. د حساب د تلپاتې ړنګولو د تایید لپاره خپل پټ نوم ولیکئ.',
        },
        navigation: {
            brand: 'نکاح کنیکټ',
            dashboard: 'ډشبورډ',
            profile: 'زما پروفایل',
            discovery: 'د مناسبې جوړې لټون',
            interests: 'لېوالتیاوې',
            family: 'د کورنۍ ګډون',
            messaging: 'پیغامونه',
            identityVerification: 'د هویت تایید',
            settings: 'امستنې',
        },
        dashboard: {
            intro: 'ستاسو د سفر د پیل لپاره یو خصوصي او باوري ځای.',
            overview: 'عمومي کتنه',
            profileCompletion: 'د پروفایل بشپړول',
            profilePending: 'د پیل لپاره خپل خصوصي پروفایل جوړ کړئ.',
            privacyNote:
                'ستاسو د پروفایل خصوصي معلومات په دې ډشبورډ کې نه ښکاري.',
            nextSteps: 'د راتلونکو ګامونو لپاره بنسټ',
            nextStepsDescription:
                'ستاسو حساب چمتو دی. د نکاح کنیکټ د تجربې لپاره نورې اسانتیاوې ژر راځي.',
            upcomingFeatures: 'د غړو ځانګړنې',
            upcomingFeaturesDescription:
                'د غړو لټون اوس فعال دی. نورې برخې به د پلېټفارم له پراختیا سره چمتو شي.',
            profileCreated: 'ستاسو پروفایل چمتو دی. هر وخت یې کتل او سمولای شئ.',
            features: {
                discovery:
                    'د غړو پروفایلونه وګورئ او د مهمو معلوماتو له مخې یې ولټوئ.',
                interests:
                    'د واده د خصوصي لېوالتیا غوښتنې واستوئ او سمبالې یې کړئ.',
                family: 'د څرګند او محدود لاسرسي لپاره د کورنۍ یو باوري غړی راوبلئ.',
            },
        },
        identityVerification: {
            title: 'د هویت تایید',
            description: 'د شخصي مدیر ارزونې لپاره د هویت اسناد واستوئ.',
            privacyNotice:
                'اسناد په شخصي ډول ساتل کېږي او په پروفایل یا لټون کې نه ښکاري.',
            aiDecisionNotice:
                'که په راتلونکي کې اتومات تحلیل ورزیات شي، غوښتنې به نه مني او نه به یې ردوي. وروستۍ پرېکړه تل د مدیر ده.',
            uploadDocuments: 'د هویت اسناد پورته کول',
            allowedFormats: 'منل شوې بڼې: JPEG، PNG یا PDF.',
            maximumFileSize: 'د هر فایل تر ټولو لویه کچه: ۵ مېګابایټه.',
            documentType: 'د سند ډول',
            tazkira: 'د افغانستان تذکره',
            passport: 'پاسپورټ',
            nationalId: 'د ملي هویت سند',
            otherDocument: 'بل د هویت سند',
            submitted: 'لېږل شوی',
            underReview: 'تر ارزونې لاندې',
            approved: 'تایید شوی',
            rejected: 'رد شوی',
            rejectionReason: 'د ردولو دلیل',
            adminReview: 'د مدیر ارزونه',
            originalDocument: 'اصلي سند',
            noPublicIdentityData:
                'د هویت سند جزئیات شخصي دي او په عامه پروفایل یا لټون کې هېڅکله نه ښکاري.',
            addDocument: 'بل سند زیاتول',
            removeDocument: 'سند لرې کول',
            chooseFile: 'فایل وټاکئ',
            noFileSelected: 'فایل نه دی ټاکل شوی',
            noRequests: 'تر اوسه د هویت غوښتنه نشته',
            noRequestsDescription:
                'کله چې چمتو یاست، سند د مدیر خصوصي ارزونې ته واستوئ.',
            requestNumber: 'غوښتنه',
            submittedAt: 'لېږل شوی',
            documentCount: 'اسناد',
            submitRequest: 'ارزونې ته لېږل',
            submittingRequest: 'اسناد لېږل کېږي...',
            viewRequest: 'غوښتنه کتل',
            analysisTitle: 'د OCR مرسته',
            analysisPending: 'په کتار کې',
            analysisProcessing: 'پروسس کېږي',
            analysisCompleted: 'ارزونې ته چمتو',
            analysisFailed: 'شتون نه لري',
            analysisNotConfigured: 'سیمه‌ییز OCR نه دی تنظیم شوی.',
            analysisNotice:
                'OCR یوازې د انساني ارزونې د مرستې لپاره متن راباسي. هویت نه تاییدوي او د منلو پرېکړه نه کوي.',
            extractedText: 'راایستل شوی متن',
            confidence: 'د OCR ډاډ',
            pageCount: 'پروسس شوې پاڼې',
            analysisWarnings: 'د ارزونې یادښتونه',
            noExtractedText: 'لوستل کېدونکی متن راونه ایستل شو.',
            downloadOriginal: 'اصلي سند ښکته کول',
            previewDocument: 'د سند مخکتنه',
            humanDecision: 'د انسان پرېکړه',
            approve: 'منل',
            reject: 'ردول',
            submitDecision: 'پرېکړه ثبتول',
            decisionSaved: 'پرېکړه ثبت شوه',
            decisionLocked: 'وروستۍ پرېکړه مخکې ثبت شوې ده.',
            approveDescription: 'تایید کړئ چې اصلي سند مو ارزولی دی.',
            rejectDescription: 'دلیل ولیکئ چې له غړي سره به شریک شي.',
        },
        admin: {
            title: 'د مدیر ډشبورډ',
            description: 'حسابونه سمبال او د پلېټفارم فعالیت وڅېړئ.',
            dashboard: 'ډشبورډ',
            userManagement: 'د کاروونکو سمبالښت',
            identityVerifications: 'د هویت ارزونه',
            reportManagement: 'د راپورونو سمبالښت',
            reportManagementUnavailable: 'یوازې د منځګړو لپاره',
            logout: 'وتل',
            totalUsers: 'ټول کاروونکي',
            verifiedUsers: 'تایید شوی برېښنالیک',
            unverifiedUsers: 'نا تایید شوی برېښنالیک',
            activeUsers: 'فعال حسابونه',
            suspendedUsers: 'اوس ځنډول شوي',
            admins: 'مدیران',
            moderators: 'منځګړي',
            usersTitle: 'د کاروونکو سمبالښت',
            usersDescription: 'د حساب جزئیات او حالت ولټوئ او وڅېړئ.',
            search: 'لټون',
            searchPlaceholder: 'نوم یا برېښنالیک',
            role: 'رول',
            allRoles: 'ټول رولونه',
            userRole: 'کاروونکی',
            moderatorRole: 'منځګړی',
            adminRole: 'مدیر',
            verification: 'د برېښنالیک تایید',
            allVerification: 'د تایید ټول حالتونه',
            verified: 'تایید شوی',
            unverified: 'نا تایید شوی',
            accountStatus: 'د حساب حالت',
            allStatuses: 'ټول حالتونه',
            active: 'فعال',
            suspended: 'ځنډول شوی',
            applyFilters: 'فلټرونه پلي کړئ',
            clearFilters: 'فلټرونه پاک کړئ',
            id: 'شمېره',
            name: 'نوم',
            email: 'برېښنالیک',
            gender: 'جنسیت',
            city: 'ښار',
            country: 'هېواد',
            registered: 'ثبت شوی',
            actions: 'کړنې',
            viewDetails: 'جزئیات وګورئ',
            editUser: 'کاروونکی سمول',
            editUserDescription: 'د حساب او پروفایل منل شوي معلومات تازه کړئ.',
            saveChanges: 'بدلونونه خوندي کړئ',
            editSuccess: 'د کاروونکي معلومات تازه شول.',
            changeRole: 'رول بدلول',
            changeRoleConfirmation: 'د رول بدلون تایید',
            changeRoleDescription:
                'د رول بدلون د حساب اجازه‌لیکونه سمدستي بدلوي.',
            roleChangeReasonPlaceholder: 'د دې رول د بدلون دلیل ولیکئ',
            roleChangedSuccess: 'د کاروونکي رول بدل شو.',
            emailVerificationReset:
                'د برېښنالیک له بدلون سره تایید بیا پیلېږي او د تایید نوې برېښنالیک استول کېږي.',
            profileDetailsUnavailable:
                'دا حساب پروفایل نه لري؛ د پروفایل معلومات نه شي سمېدای.',
            noUsers: 'کاروونکي ونه موندل شول',
            noUsersDescription: 'د لټون یا فلټرونو بدلولو هڅه وکړئ.',
            showing: 'ښودل کېږي',
            of: 'له',
            previous: 'مخکینی',
            next: 'راتلونکی',
            backToUsers: 'کاروونکو ته بېرته ستنېدل',
            userDetails: 'د کاروونکي جزئیات',
            emailStatus: 'د برېښنالیک حالت',
            registrationDate: 'د ثبت نېټه',
            suspensionDate: 'د ځنډ نېټه',
            suspensionExpiry: 'د ځنډ پای',
            suspensionReason: 'د ځنډ دلیل',
            notProvided: 'نه دی ورکړل شوی',
            suspendAccount: 'حساب وځنډوئ',
            reactivateAccount: 'حساب بېرته فعال کړئ',
            suspendConfirmation: 'د حساب د ځنډ تایید',
            suspendDescription:
                'کاروونکی به د ځنډ تر مودې حساب ته لاسرسی ونه لري.',
            reactivateConfirmation: 'د حساب د بیا فعالولو تایید',
            reactivateDescription: 'د دې حساب لاسرسی به بېرته فعال شي.',
            reason: 'دلیل',
            reasonPlaceholder: 'د اداري اقدام دلیل ولیکئ',
            expiry: 'د پای وخت',
            expiryHint: 'د نامحدود ځنډ لپاره یې تش پرېږدئ.',
            confirm: 'تایید',
            cancel: 'لغوه کول',
            submitting: 'لېږل کېږي…',
            suspendSuccess: 'حساب وځنډول شو.',
            reactivateSuccess: 'حساب بېرته فعال شو.',
            actionFailed: 'کړنه بشپړه نه شوه. بیا هڅه وکړئ.',
            close: 'بندول',
            female: 'ښځه',
            male: 'نارینه',
            otherGender: 'نور',
        },
        profile: {
            createTitle: 'خپل پروفایل جوړ کړئ',
            editTitle: 'خپل پروفایل سم کړئ',
            showTitle: 'زما پروفایل',
            description:
                'یوازې هغه معلومات شریک کړئ چې وړاندې کول یې درته مناسب وي.',
            privacyNote:
                'ستاسو بشپړ پروفایل شخصي دی. تایید شوي غړي په لټون کې محدود معلومات لیدلای شي؛ د لیدلو تنظیمات لا نشته.',
            fullName: 'بشپړ نوم',
            gender: 'جنسیت',
            dateOfBirth: 'د زېږېدو نېټه',
            country: 'هېواد',
            city: 'ولایت یا ښار',
            education: 'زده‌کړه',
            occupation: 'دنده یا مسلک',
            maritalStatus: 'د واده اوسنی حالت',
            bio: 'زما په اړه',
            optional: 'اختیاري',
            selectOption: 'یو انتخاب وکړئ',
            female: 'ښځه',
            male: 'سړی',
            other: 'بل',
            neverMarried: 'تر اوسه یې واده نه دی کړی',
            divorced: 'طلاق شوی',
            widowed: 'کونډ/کونډه',
            save: 'پروفایل ثبتول',
            saving: 'ثبتېږي...',
            edit: 'پروفایل سمول',
            completion: 'د پروفایل بشپړتیا',
            minimumAge:
                'ستاسو عمر باید د واده لپاره ټاکل شوي لږ تر لږه قانوني عمر پوره کړي.',
            photosTitle: 'د پروفایل انځورونه',
            photosDescription:
                'هغه انځورونه وټاکئ چې شریکوئ یې او د لاسرسي غوښتنې په پاملرنې سمبالې کړئ.',
            managePhotos: 'انځورونه سمبالول',
            uploadPhoto: 'انځور زیاتول',
            uploadingPhoto: 'پورته کېږي...',
            choosePhoto: 'د پورته کولو لپاره انځور وټاکئ',
            photoLimit: 'تر {count} انځورونو زیاتولای شئ.',
            primaryPhoto: 'اصلي انځور',
            setPrimary: 'اصلي ټاکل',
            removePhoto: 'انځور لرې کول',
            confirmRemove: 'دا انځور له خپل پروفایل څخه لرې کړئ؟',
            noPhotos: 'تر اوسه مو انځور نه دی زیات کړی.',
            accessRequests: 'انځور ته د لاسرسي غوښتنې',
            noAccessRequests: 'د انځور د لاسرسي غوښتنه نشته.',
            requestFrom: 'غوښتنه د {name} له لوري',
            approve: 'منل',
            reject: 'ردول',
            revoke: 'لاسرسی لغوه کول',
            notEligible: 'د انځورونو سمبالولو مخکې خپل پروفایل بشپړ کړئ.',
            eligibleOnly:
                'یوازې وړ پروفایلونه انځورونه زیاتولای او د لاسرسي غوښتنې سمبالولای شي.',
            settingPrimary: 'تازه کېږي...',
            removingPhoto: 'لرې کېږي...',
            approvingRequest: 'منل کېږي...',
            rejectingRequest: 'رد کېږي...',
            revokingAccess: 'لغوه کېږي...',
        },
        discovery: {
            title: 'غړي ولټوئ',
            description:
                'د لاندې فلټرونو په وسیله د تایید شویو غړو پروفایلونه ولټوئ.',
            privacyNote:
                'لټون یوازې تایید شویو غړو ته د پروفایل محدود معلومات ښيي. په دې پړاو کې د لیدلو یا رضایت تنظیم نشته.',
            filters: 'د لټون فلټرونه',
            minimumAge: 'لږ تر لږه عمر',
            maximumAge: 'تر ټولو لوړ عمر',
            country: 'هېواد',
            city: 'ولایت یا ښار',
            education: 'زده‌کړه',
            maritalStatus: 'د واده حالت',
            anyValue: 'ټول',
            search: 'لټون',
            searching: 'لټون کېږي...',
            reset: 'فلټرونه پاکول',
            results: 'د غړو پروفایلونه',
            resultCount: 'موندل شوي پروفایلونه: {count}',
            emptyTitle: 'پروفایل ونه موندل شو',
            emptyDescription:
                'د نورو پروفایلونو د لیدلو لپاره فلټرونه بدل یا پاک کړئ.',
            age: 'عمر: {age}',
            pageOf: 'پاڼه {current} له {total} څخه',
            previousPage: 'مخکینۍ پاڼه',
            nextPage: 'بله پاڼه',
            sendInterest: 'د واده لېوالتیا واستوئ',
            sendingInterest: 'لېږل کېږي...',
            interestAlreadyExists:
                'دې غړي تاسو ته د لېوالتیا غوښتنه استولې ده. د ترلاسه شویو غوښتنو په برخه کې یې وګورئ.',
            openConversation: 'خبرې پرانیستل',
            openingConversation: 'پرانیستل کېږي...',
            requestPhotoAccess: 'انځور ته د لاسرسي غوښتنه',
            requestingPhotoAccess: 'غوښتنه کېږي...',
            photoAccessPending: 'غوښتنه د ځواب په تمه',
            photoAccessApproved: 'لاسرسی ومنل شو',
            photoAccessRejected: 'غوښتنه رد شوه',
            photoAccessRevoked: 'لاسرسی لغوه شو',
            photoAccessDescription:
                'انځورونه یوازې د غړي له منلو وروسته شریکېږي.',
            viewFullScreen: 'بشپړه پرده کې کتل',
        },
        interests: {
            title: 'د واده د لېوالتیا غوښتنې',
            description:
                'هغه خصوصي غوښتنې سمبالې کړئ چې تاسو استولې یا ترلاسه کړې دي.',
            sent: 'استول شوې غوښتنې',
            received: 'ترلاسه شوې غوښتنې',
            emptySentTitle: 'تاسو غوښتنه نه ده استولې',
            emptySentDescription:
                'کله چې د لېوالتیا غوښتنه واستوئ، دلته به ښکاره شي.',
            emptyReceivedTitle: 'د لېوالتیا غوښتنه نشته',
            emptyReceivedDescription:
                'تاسو ته استول شوې غوښتنې به دلته ښکاره شي.',
            pending: 'د ځواب په تمه',
            accepted: 'منل شوې',
            rejected: 'رد شوې',
            withdrawn: 'بېرته اخیستل شوې',
            accept: 'منل',
            accepting: 'منل کېږي...',
            reject: 'ردول',
            rejecting: 'رد کېږي...',
            withdraw: 'بېرته اخیستل',
            withdrawing: 'بېرته اخیستل کېږي...',
            requestedAt: 'د غوښتنې نېټه: {date}',
            noProfileName: 'پروفایل نشته',
        },
        family: {
            title: 'د کورنۍ ګډون',
            description:
                'د محدود او څرګند اجازې له مخې د کورنۍ یو باوري غړی راوبلئ.',
            privacyNote:
                'بلنه تر منلو مخکې هېڅ لاسرسی نه ورکوي. بلل شوی کس ستاسو پروفایل نه شي سمولای او لېوالتیاوې، د حساب امستنې یا د اړیکې معلومات نه شي لیدلای.',
            emailDeliveryNote:
                'بلنې د برېښنالیک له لارې نه لېږل کېږي. کس باید د همدې تایید شوي برېښنالیک له لارې ننوځي، څو بلنه وویني او ځواب ورکړي.',
            inviteTitle: 'د کورنۍ غړی راوبلئ',
            inviteDescription:
                'یوازې هغه تایید شوی حساب چې ورکړل شوی برېښنالیک کاروي، بلنه منلای شي.',
            email: 'د بلل شوي کس برېښنالیک',
            relationship: 'خپلوي',
            parent: 'مور یا پلار',
            sibling: 'ورور یا خور',
            other: 'بل',
            permission: 'د پروفایل د محدودو معلوماتو د لیدلو اجازه',
            permissionDescription:
                'که ومنل شي، غړی یوازې ستاسو نوم، جنسیت، عمر، هېواد، ښار او زده‌کړه لیدلای شي.',
            send: 'بلنه ولېږئ',
            sending: 'لېږل کېږي...',
            sent: 'لېږل شوې بلنې',
            received: 'ترلاسه شوې بلنې',
            emptySentTitle: 'بلنه مو نه ده لېږلې',
            emptySentDescription:
                'ستاسو جوړې شوې بلنې به دلته ښکاره شي. د بلل شوي کس برېښنالیک نه ښودل کېږي.',
            emptyReceivedTitle: 'بلنه نشته',
            emptyReceivedDescription:
                'ستاسو تایید شوي برېښنالیک ته استول شوې بلنې به دلته ښکاره شي.',
            pending: 'د ځواب په تمه',
            accepted: 'منل شوې',
            rejected: 'رد شوې',
            revoked: 'لغوه شوې',
            accept: 'منل',
            accepting: 'منل کېږي...',
            reject: 'ردول',
            rejecting: 'رد کېږي...',
            revoke: 'لاسرسی لغوه کړئ',
            revoking: 'لغوه کېږي...',
            leave: 'ګډون پای ته ورسوئ',
            leaving: 'پای ته رسېږي...',
            viewLimitedProfile: 'محدود پروفایل وګورئ',
            limitedProfileTitle: 'د پروفایل محدود معلومات',
            fullName: 'نوم',
            gender: 'جنسیت',
            age: 'عمر',
            country: 'هېواد',
            city: 'ښار',
            education: 'زده‌کړه',
            back: 'د کورنۍ ګډون ته بېرته ستنېدل',
            previousPage: 'مخکینۍ پاڼه',
            nextPage: 'بله پاڼه',
            female: 'ښځه',
            male: 'سړی',
            profileUnavailable: 'نه دی ورکړل شوی',
        },
        messaging: {
            title: 'پیغامونه',
            description:
                'له هغو غړو سره خصوصي خبرې چې پیغام ورلېږل ورته اجازه لري.',
            emptyTitle: 'تر اوسه خبرې نشته',
            emptyDescription: 'له منل شوې لېوالتیا وروسته خبرې اترې چمتو کېږي.',
            noPreview: 'تر اوسه پیغام نشته',
            loading: 'پیغامونه پورته کېږي...',
            loadError: 'پیغامونه پورته نه شول.',
            retry: 'بیا هڅه',
            unread: 'نا لوستل شوی',
            archived: 'زېرمه شوی',
            open: 'خبرې پرانیستل',
            back: 'پیغامونو ته بېرته ستنېدل',
            composerLabel: 'پیغام ولیکئ',
            placeholder: 'پیغام ولیکئ...',
            send: 'لېږل',
            sending: 'لېږل کېږي...',
            messageTooLong: 'پیغام تر ۲٬۰۰۰ تورو پورې کېدای شي.',
            sendFailed: 'پیغام ونه لېږل شو. بیا هڅه وکړئ.',
            loadOlder: 'زاړه پیغامونه پورته کول',
            loadingOlder: 'زاړه پیغامونه پورته کېږي...',
            pollingError: 'نوي پیغامونه ونه کتل شول؛ لږ وروسته بیا هڅه کوو.',
            messageSent: 'لېږل شوی',
            messageRead: 'لوستل شوی',
            typing: 'د لیکلو په حال کې...',
            typingError: 'د لیکلو حالت تازه نه شو.',
            reactionPicker: 'د پیغام غبرګونونه',
            addReaction: 'غبرګون ورزیاتول',
            removeReaction: 'غبرګون لرې کول',
            reactionError: 'ستاسو غبرګون تازه نه شو. بیا هڅه وکړئ.',
            archive: 'زېرمه کول',
            restore: 'بېرته راوستل',
            archiveActionLabel: 'خبرې زېرمه کول',
            restoreActionLabel: 'خبرې بېرته راوستل',
            confirmArchive: 'دا خبرې یوازې ستاسو د حساب لپاره زېرمه شي؟',
            confirmRestore: 'دا خبرې بېرته ستاسو لېست ته راوګرځول شي؟',
            block: 'غړی بندول',
            unblock: 'د غړي بندیز لرې کول',
            blockActionLabel: 'غړی بندول',
            unblockActionLabel: 'د غړي بندیز لرې کول',
            confirmBlock:
                'دا غړی بند شي؟ تر هغه چې له دواړو حسابونو یو بل بند کړی وي، پیغام نه شئ لېږلای.',
            confirmUnblock: 'د دې غړي بندیز لرې شي؟',
            blockedNote:
                'تاسو دا غړی بند کړی دی. تر بندیز لرې کولو او د مقابل لوري د بندیز تر نشتوالي پیغامونه نه شئ لېږلای.',
            report: 'راپور',
            reportTitle: 'د دې غړي راپور',
            reportReason: 'دلیل',
            reportDetails: 'نور جزییات (اختیاري)',
            submitReport: 'راپور لېږل',
            submittingReport: 'لېږل کېږي...',
            cancel: 'لغوه کول',
            reportSuccess: 'ستاسو راپور ثبت شو.',
            reportError: 'راپور ونه لېږل شو. بیا هڅه وکړئ.',
            actions: 'د خبرو کړنې',
            reasonRequired: 'د راپور دلیل ولیکئ.',
        },
        notifications: {
            title: 'خبرتیاوې',
            bell: 'خبرتیاوې پرانیستل',
            unreadCount: '{count} نالوستل شوې خبرتیاوې',
            newMessage: 'تاسو یو نوی پیغام ترلاسه کړی دی.',
            markAllRead: 'ټولې لوستل شوې ونښه کول',
            empty: 'اوس مهال نوې خبرتیا نشته.',
            loading: 'خبرتیاوې پورته کېږي...',
            error: 'خبرتیاوې پورته یا تازه نه شوې.',
            retry: 'بیا هڅه',
        },
    },
} satisfies Record<Locale, LocaleMessages>;
