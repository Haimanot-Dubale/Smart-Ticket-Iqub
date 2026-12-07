<?php

namespace App\Services\Sms;

interface SmsGateway
{
    /** Throws on failure. */
    public function send(string $phone, string $message): void;
}
