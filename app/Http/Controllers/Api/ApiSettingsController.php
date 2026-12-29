<?php

namespace App\Http\Controllers\Api;

use App\Actions\Accounts\CreateApiKey;
use App\Actions\Accounts\RemoveApiKey;
use App\Http\Controllers\Controller;
use App\Services\Admin\AuditService;
use Illuminate\Http\Request;

class ApiSettingsController extends Controller
{
    public function update(Request $request)
    {
        // Demo mode: prevent API settings changes
        if (is_demo_mode()) {
            return redirect()->to(route('profile.edit').'#section-api')
                ->with('error', __('messages.demo_mode_restriction'));
        }

        $user = auth()->user();
        $enableApi = $request->boolean('enable_api');
        $plaintextKey = null;

        // Saved as it stands, the key is neither changed nor shown again.
        if ($enableApi && ! $user->api_key) {
            $plaintextKey = app(CreateApiKey::class)->handle($user);
            AuditService::log(AuditService::API_KEY_GENERATED, $user->id);
        } elseif (! $enableApi && $user->api_key) {
            app(RemoveApiKey::class)->handle($user);
            AuditService::log(AuditService::API_KEY_DISABLED, $user->id);
        }

        return redirect()->to(route('profile.edit').'#section-api')
            ->with('message', 'API settings updated successfully')
            ->with('show_new_api_key', $plaintextKey !== null)
            ->with('new_api_key', $plaintextKey);
    }
}
