<?php

namespace App\Http\Controllers\Configuration;

use App\Domain\Company\Settings\PreferenceCatalog;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Company\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Configuración › Preferencias. La pantalla se arma a partir de
 * PreferenceCatalog (definiciones + valores actuales).
 */
class PreferencesController extends Controller
{
    public function __construct(
        private readonly Preferences $preferences,
        private readonly CompanyContext $context,
    ) {}

    public function edit(Request $request): Response
    {
        $values = $this->preferences->all();
        $groups = [];

        foreach (PreferenceCatalog::groups() as $group => $label) {
            $fields = [];

            foreach (PreferenceCatalog::definitions() as $key => $d) {
                if ($d['group'] !== $group) {
                    continue;
                }

                $fields[] = [
                    'key' => $key,
                    'label' => $d['label'],
                    'help' => $d['help'] ?? null,
                    'type' => $d['type'],
                    'value' => $values[$key],
                    'default' => $d['default'],
                    'min' => $d['min'] ?? null,
                    'max' => $d['max'] ?? null,
                    'suffix' => $d['suffix'] ?? null,
                    'options' => array_map(
                        fn (int|string $value, string $text) => ['value' => (string) $value, 'label' => $text],
                        array_keys($d['options'] ?? []),
                        array_values($d['options'] ?? []),
                    ),
                ];
            }

            if ($fields !== []) {
                $groups[] = ['key' => $group, 'label' => $label, 'fields' => $fields];
            }
        }

        return Inertia::render('configuration/preferences', [
            'groups' => $groups,
            'canEdit' => $request->user()?->can('settings.preferences') ?? false,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->can('settings.preferences'), 403);

        /** @var User $user */
        $user = $request->user();
        $input = $request->only(array_keys(PreferenceCatalog::definitions()));

        $this->preferences->update($this->context->companyOrFail(), $user, $input);
        $this->toast('Preferencias guardadas. Se aplican de inmediato.');

        return to_route('configuration.preferences.edit');
    }
}
