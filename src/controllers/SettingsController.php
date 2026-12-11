<?php

namespace samuelreichor\llmify\controllers;

use CraftCms\Cms\Cms;
use CraftCms\Cms\Http\RespondsWithFlash;
use CraftCms\Cms\Support\Facades\Plugins;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use samuelreichor\llmify\Llmify;

use function CraftCms\Cms\currentUser;
use function CraftCms\Cms\template;

class SettingsController
{
    use RespondsWithFlash;

    public function index(): Response
    {
        abort_unless(currentUser()?->isAdmin(), 403);

        return response(template('llmify/settings/index', [
            'plugin' => Llmify::getInstance(),
            'settings' => Llmify::getInstance()->getSettings(),
            'readOnly' => !Cms::config()->allowAdminChanges,
        ]));
    }

    public function saveSettings(Request $request): Response
    {
        abort_unless(currentUser()?->isAdmin() && Cms::config()->allowAdminChanges, 403);

        $plugin = Llmify::getInstance();
        $settings = array_merge($plugin->getSettings()->configData(), (array)$request->input('settings', []));

        if (!Plugins::savePluginSettings($plugin, $settings)) {
            return $this->asFailure('Couldn\'t save plugin settings.', [
                'errors' => $plugin->getSettings()->errors->toArray(),
            ]);
        }

        return $this->asSuccess('Plugin settings saved.');
    }
}
