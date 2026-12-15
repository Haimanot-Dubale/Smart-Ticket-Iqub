<?php

namespace App\Support;

class SmsPresets
{
    /** Values the super admin can use inside parameter values and templates. */
    public const PROVIDER_PLACEHOLDERS = ['phone', 'message', 'sender', 'identifier', 'token', 'username', 'password'];

    public const TEMPLATE_PLACEHOLDERS = [
        'buyer_name', 'ticket_number', 'lottery_name', 'round_no', 'price', 'reference', 'agent_name', 'prize', 'rank', 'check_link',
    ];

    public static function blank(): array
    {
        return [
            'url' => '', 'method' => 'POST', 'body_format' => 'json', 'auth' => 'none', 'auth_header' => 'X-API-Key',
            'sender' => '', 'identifier' => '', 'phone_format' => 'e164plus',
            'params' => [['name' => 'to', 'value' => '{phone}'], ['name' => 'message', 'value' => '{message}']],
            'success_path' => '', 'success_value' => '', 'note' => '',
        ];
    }

    public static function providers(): array
    {
        $note = fn (string $text) => ['note' => $text];

        return [
            'afromessage' => ['label' => 'AfroMessage', 'config' => array_merge(self::blank(), [
                'url' => 'https://api.afromessage.com/api/send', 'auth' => 'bearer',
                'params' => [
                    ['name' => 'to', 'value' => '{phone}'], ['name' => 'message', 'value' => '{message}'],
                    ['name' => 'from', 'value' => '{identifier}'], ['name' => 'sender', 'value' => '{sender}'],
                ],
                'success_path' => 'acknowledge', 'success_value' => 'success',
            ], $note('Token = your API key. Identifier = your Identifier ID. Sender = your approved sender name (leave empty if you have none). Send a test message and read the reply.'))],
            'geezsms' => ['label' => 'GeezSMS', 'config' => array_merge(self::blank(), [
                'url' => 'https://api.geezsms.com/api/v1/sms/send', 'phone_format' => 'e164',
                'auth' => 'header', 'auth_header' => 'X-GeezSMS-Key',
                'params' => [
                    ['name' => 'token', 'value' => '{token}'], ['name' => 'phone', 'value' => '{phone}'],
                    ['name' => 'msg', 'value' => '{message}'], ['name' => 'shortcode_id', 'value' => '{identifier}'],
                ],
            ], $note('Preset based on the GeezSMS error message (key in the X-GeezSMS-Key header or a token field). Check the endpoint and field names against your GeezSMS dashboard API page. Paste your API key into API key / token, Save, then Send test. Identifier = shortcode/sender ID if they gave you one.'))],
            'smsethiopia' => ['label' => 'SMS Ethiopia', 'config' => array_merge(self::blank(), [
                'auth' => 'basic',
            ], $note('Enter the endpoint and field names from the SMS Ethiopia developer documentation. They give you a username and password.'))],
            'negarit' => ['label' => 'Negarit SMS', 'config' => array_merge(self::blank(), [
                'auth' => 'header',
            ], $note('Enter the endpoint, field names and API key header from the Negarit SMS API documentation.'))],
            'hahu' => ['label' => 'Hahu Cloud SMS', 'config' => array_merge(self::blank(), [
                'auth' => 'header',
            ], $note('Enter the endpoint, field names and API key header from your Hahu Cloud documentation.'))],
            'ethiotelecom' => ['label' => 'Ethio telecom (direct)', 'config' => array_merge(self::blank(), [
                'auth' => 'basic',
            ], $note('Only if Ethio telecom gave you an HTTP SMS gateway. Enter the details from their integration document.'))],
        ];
    }

    public static function templates(): array
    {
        return [
            'paid' => ['label' => 'Ticket sold and paid', 'body' => 'Smart Ticket Iqub: {buyer_name}, ticket #{ticket_number} of {lottery_name} Round {round_no} is sold to you and PAID ({price}). Ref {reference}. Check: {check_link}'],
            'reserved' => ['label' => 'Ticket booked, not paid', 'body' => 'Smart Ticket Iqub: {buyer_name}, ticket #{ticket_number} of {lottery_name} Round {round_no} is booked for you, NOT PAID. Please pay {price}. Ref {reference}. Check: {check_link}'],
            'reminder' => ['label' => 'Payment reminder', 'body' => 'Smart Ticket Iqub: {buyer_name}, reminder: please pay {price} for ticket #{ticket_number} of {lottery_name} Round {round_no}. Ref {reference}'],
            'released' => ['label' => 'Booking cancelled', 'body' => 'Smart Ticket Iqub: {buyer_name}, your booking of ticket #{ticket_number} of {lottery_name} Round {round_no} has been cancelled.'],
            'booked' => ['label' => 'Online booking received (to customer)', 'enabled' => false, 'body' => 'Smart Ticket Iqub: {buyer_name}, you booked ticket(s) #{ticket_number} of {lottery_name} Round {round_no}. Pay {price} within {hold_minutes} minutes: Telebirr {telebirr}, CBE {cbe}. Ref {reference}. Status: {check_link}'],
            'agentnew' => ['label' => 'New online booking (to agent)', 'enabled' => false, 'body' => 'Smart Ticket Iqub: new booking {reference} from {buyer_name}: ticket(s) #{ticket_number}, {price}. Open the app to accept or reject.'],
            'winner' => ['label' => 'Winner', 'body' => 'Smart Ticket Iqub: Congratulations {buyer_name}! Ticket #{ticket_number} of {lottery_name} Round {round_no} won prize rank {rank}: {prize}.'],
        ];
    }
}
