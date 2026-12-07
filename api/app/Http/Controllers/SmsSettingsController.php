<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\SmsProvider;
use App\Models\SmsTemplate;
use App\Services\Sms\HttpGateway;
use App\Support\Phone;
use App\Support\SmsPresets;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Super admin only (see routes). Secrets are written here and never sent back. */
class SmsSettingsController extends Controller
{
    public function show()
    {
        return [
            'providers' => SmsProvider::orderBy('priority')->orderBy('id')->get()->map->toApi(),
            'templates' => SmsTemplate::orderBy('id')->get(),
            'template_placeholders' => SmsPresets::TEMPLATE_PLACEHOLDERS,
            'provider_placeholders' => SmsPresets::PROVIDER_PLACEHOLDERS,
        ];
    }

    public function store(Request $request)
    {
        $data = $request->validate(['label' => 'required|string|max:80']);
        $key = 'custom-'.Str::lower(Str::random(6));
        $provider = SmsProvider::create([
            'key' => $key, 'label' => trim($data['label']), 'enabled' => false,
            'priority' => (int) SmsProvider::max('priority') + 10, 'config' => SmsPresets::blank(),
        ]);
        AuditLog::record('sms.provider.created', null, null, ['provider' => $provider->label]);

        return response()->json($provider->toApi(), 201);
    }

    public function update(Request $request, int $id)
    {
        $provider = SmsProvider::findOrFail($id);
        $data = $request->validate([
            'label' => 'required|string|max:80',
            'enabled' => 'required|boolean',
            'priority' => 'required|integer|min:1|max:999',
            'config.url' => ['nullable', 'string', 'max:300', 'url:https'],
            'config.method' => ['required', Rule::in(['POST', 'GET'])],
            'config.body_format' => ['required', Rule::in(['json', 'form', 'query'])],
            'config.auth' => ['required', Rule::in(['none', 'bearer', 'basic', 'header'])],
            'config.auth_header' => 'nullable|string|max:60|regex:/^[A-Za-z0-9\-_]+$/',
            'config.sender' => 'nullable|string|max:60',
            'config.identifier' => 'nullable|string|max:60',
            'config.phone_format' => ['required', Rule::in(['e164plus', 'e164', 'local', 'national'])],
            'config.params' => 'required|array|max:15',
            'config.params.*.name' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_.\-\[\]]+$/'],
            'config.params.*.value' => 'nullable|string|max:200',
            'config.success_path' => 'nullable|string|max:60',
            'config.success_value' => 'nullable|string|max:60',
            'config.note' => 'nullable|string|max:400',
            'token' => 'nullable|string|max:500',
            'username' => 'nullable|string|max:200',
            'password' => 'nullable|string|max:200',
            'clear' => 'nullable|array',
            'clear.*' => Rule::in(['token', 'username', 'password']),
        ]);
        abort_if($data['enabled'] && blank($data['config']['url'] ?? null), 422, 'Enter the provider address (URL) before enabling it.');

        $secrets = $provider->secrets ?? [];
        foreach (['token', 'username', 'password'] as $name) {
            if (filled($data[$name] ?? null)) {
                $secrets[$name] = $data[$name];
            }
        }
        foreach ($data['clear'] ?? [] as $name) {
            unset($secrets[$name]);
        }

        $provider->update([
            'label' => trim($data['label']), 'enabled' => $data['enabled'], 'priority' => $data['priority'],
            'config' => $data['config'] + ['url' => ''], 'secrets' => $secrets ?: null,
        ]);
        AuditLog::record('sms.provider.updated', null, null, ['provider' => $provider->label, 'enabled' => $provider->enabled]);

        return $provider->toApi();
    }

    public function destroy(int $id)
    {
        $provider = SmsProvider::findOrFail($id);
        AuditLog::record('sms.provider.deleted', null, null, ['provider' => $provider->label]);
        $provider->delete();

        return response()->noContent();
    }

    /** Sends one real SMS through this provider only, and shows the provider's reply. */
    public function test(Request $request, int $id)
    {
        $data = $request->validate(['phone' => 'required|string']);
        $phone = Phone::normalize($data['phone']);
        abort_unless($phone, 422, 'Phone must be 9 digits starting with 9 or 7.');

        $provider = SmsProvider::findOrFail($id);
        $result = (new HttpGateway($provider))->send($phone, 'Smart Ticket Iqub: test message. SMS is working.');
        AuditLog::record('sms.provider.tested', null, null, ['provider' => $provider->label, 'ok' => $result['ok']]);

        return $result;
    }

    public function updateTemplate(Request $request, string $key)
    {
        $template = SmsTemplate::where('key', $key)->firstOrFail();
        $data = $request->validate(['body' => 'required|string|min:5|max:480', 'enabled' => 'required|boolean']);

        preg_match_all('/\{(\w+)\}/', $data['body'], $found);
        $unknown = array_diff($found[1], SmsPresets::TEMPLATE_PLACEHOLDERS);
        abort_if($unknown, 422, 'Unknown placeholder: {'.implode('}, {', $unknown).'}');

        $template->update($data);
        AuditLog::record('sms.template.updated', null, null, ['template' => $key, 'enabled' => $data['enabled']]);

        return $template;
    }
}
