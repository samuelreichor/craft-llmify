<?php

namespace samuelreichor\llmify\services;

use samuelreichor\llmify\Constants;
use Throwable;

use function CraftCms\Cms\currentUser;

class PermissionService
{
    /**
     * @throws Throwable
     */
    public static function requireEditContentSettings(): bool
    {
        if (!currentUser()?->can(Constants::PERMISSION_EDIT_CONTENT)) {
            abort(403);
        }

        return true;
    }

    /**
     * @throws Throwable
     */
    public static function requireEditSiteSettings(): bool
    {
        if (!currentUser()?->can(Constants::PERMISSION_EDIT_SITE)) {
            abort(403);
        }

        return true;
    }

    /**
     * @throws Throwable
     */
    public static function requireViewDashboard(): bool
    {
        if (!currentUser()?->can(Constants::PERMISSION_VIEW_DASHBOARD)) {
            abort(403);
        }

        return true;
    }

    /**
     * @throws Throwable
     */
    public static function canGenerate(): bool
    {
        if (currentUser()?->can(Constants::PERMISSION_GENERATE)) {
            return true;
        }

        return false;
    }

    /**
     * @throws Throwable
     */
    public static function canClear(): bool
    {
        if (currentUser()?->can(Constants::PERMISSION_CLEAR)) {
            return true;
        }

        return false;
    }

    /**
     * @throws Throwable
     */
    public static function canViewSidebarPanel(): bool
    {
        if (currentUser()?->can(Constants::PERMISSION_VIEW_SIDEBAR_PANEL)) {
            return true;
        }

        return false;
    }
}
