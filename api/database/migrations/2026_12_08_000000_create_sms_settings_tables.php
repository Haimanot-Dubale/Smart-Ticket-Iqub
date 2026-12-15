<?php

use App\Models\SmsProvider;
use App\Models\SmsTemplate;
use App\Support\SmsPresets;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_providers', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('label', 80);
            $table->boolean('enabled')->default(false);
            $table->integer('priority')->default(10);
            $table->jsonb('config');
            $table->text('secrets')->nullable(); // encrypted JSON: token, username, password
            $table->timestamps();
        });

        Schema::create('sms_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 20)->unique();
            $table->string('label', 80);
            $table->text('body');
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        Schema::table('sms_messages', function (Blueprint $table) {
            $table->string('provider', 80)->nullable();
        });

        $priority = 10;
        foreach (SmsPresets::providers() as $key => $preset) {
            SmsProvider::create([
                'key' => $key, 'label' => $preset['label'], 'enabled' => false,
                'priority' => $priority += 10, 'config' => $preset['config'],
            ]);
        }
        foreach (SmsPresets::templates() as $key => $t) {
            SmsTemplate::create(['key' => $key, 'label' => $t['label'], 'body' => $t['body'], 'enabled' => $t['enabled'] ?? true]);
        }
    }

    public function down(): void
    {
        Schema::table('sms_messages', fn (Blueprint $table) => $table->dropColumn('provider'));
        Schema::dropIfExists('sms_templates');
        Schema::dropIfExists('sms_providers');
    }
};
