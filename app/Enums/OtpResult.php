<?php

namespace App\Enums;

enum OtpResult
{
    case Verified;
    case Expired;
    case Invalid;
    case RateLimited;
}
