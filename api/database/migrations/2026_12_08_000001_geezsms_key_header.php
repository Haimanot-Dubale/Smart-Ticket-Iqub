<?php

use App\Models\SmsProvider;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** GeezSMS accepts the key in the X-GeezSMS-Key header. Only touch the row if nobody changed its auth. */
    public function up(): void
    {
        $provider = SmsProvider::where('key', 'geezsms')->first();
        if ($provider && ($provider->config['auth'] ?? 'none') === 'none') {
            $provider->update(['config' => array_merge($provider->config, ['auth' => 'header', 'auth_header' => 'X-GeezSMS-Key'])]);
        }
    }

    public function down(): void {}
};
