<?php

namespace App\Enums;

enum ReminderChannel: string
{
    case Sms = 'SMS';
    case Email = 'Email';
    case WhatsApp = 'WhatsApp';
}
