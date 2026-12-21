<?php

namespace App\Enums;

enum IdentityDocumentType: string
{
    case Tazkira = 'tazkira';
    case Passport = 'passport';
    case NationalId = 'national_id';
    case Other = 'other';
}
