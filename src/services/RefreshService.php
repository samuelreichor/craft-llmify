<?php

namespace samuelreichor\llmify\services;

use craft\base\Component;

/**
 * Updating from 1.x runs the old plugin's after-request callback, which calls `refresh()` on this component.
 *
 * @deprecated in 2.0.1
 */
class RefreshService extends Component
{
    public function refresh(): void
    {
    }
}
