<?php

namespace SamuelReichor\Llmify\Enums;

use function CraftCms\Cms\currentUser;

enum Permission: string
{
    case ViewDashboard = 'llmify:view-dashboard';
    case EditContent = 'llmify:edit-content';
    case EditSite = 'llmify:edit-site';
    case Generate = 'llmify:generate';
    case Clear = 'llmify:clear';
    case ViewSidebarPanel = 'llmify:view-sidebar-panel';

    public function label(): string
    {
        return match ($this) {
            self::ViewDashboard => 'View Dashboard',
            self::EditContent => 'Edit Content Settings',
            self::EditSite => 'Edit Site Settings',
            self::Generate => 'Warm Markdown Cache',
            self::Clear => 'Clear Markdown Cache',
            self::ViewSidebarPanel => 'View sidebar panel on element edit pages',
        };
    }

    public function middleware(): string
    {
        return "can:{$this->value}";
    }

    public function allowed(): bool
    {
        return (bool) currentUser()?->can($this->value);
    }
}
