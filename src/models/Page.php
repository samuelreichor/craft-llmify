<?php

namespace samuelreichor\llmify\models;

use CraftCms\Cms\Component\Component;

/**
 * Page model
 *
 * The page data the front matter of a markdown page is built from.
 */
class Page extends Component
{
    public string $title = '';
    public string $description = '';
    public array $elementMeta = ["uri" => "", "fullUrl" => ""];
}
