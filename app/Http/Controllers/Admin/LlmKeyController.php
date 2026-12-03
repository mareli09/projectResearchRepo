<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\LlmCredentials;
use App\Http\Controllers\Controller;
use App\Services\LlmClient\LlmClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The LLM API key in "System settings" (CLAUDE.md §10, M9), System administrator only.
 * Saving or removing it asks for the administrator's password. The key is write-only: it is
 * stored encrypted, never shown again (only its last 4 characters) and never logged.
 */
class LlmKeyController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('llmkey', [
            'api_key' => ['required', 'string', 'regex:'.LlmCredentials::FORMAT],
            'current_password' => ['required', 'string', 'current_password:web'],
        ], [
            'api_key.required' => 'Paste the API key.',
            'api_key.regex' => 'This does not look like an OpenAI API key. It starts with "sk-".',
            'current_password.current_password' => 'This is not your password.',
        ]);

        LlmCredentials::store(trim($data['api_key']), $request->user());
        app()->forgetInstance(LlmClient::class);

        return redirect()->route('admin.settings')->withFragment('llm')
            ->with('status', 'LLM API key saved. Test it on Services and security. The change is in the activity log.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('llmkey', [
            'current_password' => ['required', 'string', 'current_password:web'],
        ], ['current_password.current_password' => 'This is not your password.']);

        $removed = LlmCredentials::forget($request->user());
        app()->forgetInstance(LlmClient::class);

        return redirect()->route('admin.settings')->withFragment('llm')->with('status', $removed
            ? 'LLM API key removed. Suggestions now use the top-terms fallback'.(LlmCredentials::source() === 'env' ? ', unless the .env key is set.' : '.')
            : 'No key was saved here.');
    }
}
