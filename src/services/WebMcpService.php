<?php

namespace SamuelReichor\Llmify\Services;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Support\Json;
use CraftCms\Cms\Support\Url;
use Illuminate\Support\Facades\Event;
use SamuelReichor\Llmify\Events\RegisterWebMcpToolsEvent;
use SamuelReichor\Llmify\Groups\ContentGroups;
use SamuelReichor\Llmify\Models\ContentSetting;

/**
 * Backs the browser WebMCP (`document.modelContext`) integration: the script
 * that registers the tools, and the read-only data they request. Only content
 * the public markdown routes serve is exposed.
 */
class WebMcpService
{
    public const MAX_SEARCH_LIMIT = 25;

    public const DEFAULT_SEARCH_LIMIT = 10;

    public const MIN_QUERY_LENGTH = 2;

    public const MAX_QUERY_LENGTH = 200;

    public function __construct(
        private readonly MarkdownService $markdown,
        private readonly ContentGroups $groups,
        private readonly MarkdownUrls $urls,
        private readonly PageMetadata $metadata,
    ) {}

    /**
     * Builds the JavaScript that registers the WebMCP tools with the browser
     * agent. Tool descriptors come from `getTools()`; the `execute` handlers
     * for the native tools live in the script, custom tools bring their own
     * handler source. All data values are JSON-encoded to avoid script
     * injection; custom handler source is emitted as-is and is trusted the
     * same way any registered event handler is.
     */
    public function getScript(): string
    {
        $config = Json::encode([
            'searchUrl' => Url::actionUrl('llmify/web-mcp/search'),
            'pageUrl' => Url::actionUrl('llmify/web-mcp/page'),
            'sectionsUrl' => Url::actionUrl('llmify/web-mcp/sections'),
            'defaultLimit' => self::DEFAULT_SEARCH_LIMIT,
        ]);

        $definitions = [];
        $handlerEntries = [];

        foreach ($this->getTools() as $tool) {
            $definitions[] = [
                'name' => $tool['name'],
                'description' => $tool['description'] ?? '',
                'inputSchema' => $tool['inputSchema'] ?? ['type' => 'object'],
            ];

            if (isset($tool['handler'])) {
                $handlerEntries[] = Json::encode($tool['name']).': ('.$tool['handler'].')';
            }
        }

        $tools = Json::encode($definitions);
        $customHandlers = implode(",\n    ", $handlerEntries);

        return <<<JS
(() => {
  // Chrome 149 exposes the API on navigator.modelContext; Chrome 150+ moved it
  // to document.modelContext (navigator alias deprecated). Support both.
  const ctx = document.modelContext || navigator.modelContext;
  if (!ctx || typeof ctx.registerTool !== 'function') {
    return;
  }

  const CFG = {$config};
  const TOOLS = {$tools};

  const text = (value) => ({ content: [{ type: 'text', text: value }] });

  // Escape markdown link metacharacters so content-derived titles/descriptions
  // can't forge links or inject extra list entries in the result the agent reads.
  const mdEscape = (value) => String(value ?? '').replace(/[\\[\\]()\\\\]/g, '\\\\$&').replace(/[\\r\\n]+/g, ' ');

  // Never throw out of a tool: the agent handles a text result far better than
  // a failed invocation. Non-OK responses come back as { ok: false }.
  const fetchTool = async (url) => {
    try {
      const res = await fetch(url, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
      });
      if (!res.ok) {
        return { ok: false, status: res.status };
      }
      return { ok: true, data: await res.json() };
    } catch (e) {
      return { ok: false, status: 0 };
    }
  };

  // Passed to custom tool handlers so they get the same utilities as the
  // native tools.
  const helpers = { text, fetchTool, config: CFG };

  // Handlers contributed via the RegisterWebMcpToolsEvent PHP event. A custom
  // handler with a native tool's name takes precedence, so tools can be
  // overridden.
  const customHandlers = {
    {$customHandlers}
  };

  const handlers = {
    search_content: async ({ query, limit }) => {
      const url = new URL(CFG.searchUrl, location.origin);
      url.searchParams.set('q', query);
      url.searchParams.set('limit', String(limit ?? CFG.defaultLimit));
      const r = await fetchTool(url);
      if (!r.ok) {
        return text('Search is currently unavailable on this site.');
      }
      if (!r.data.results || r.data.results.length === 0) {
        return text('No matching content found for "' + query + '".');
      }
      const lines = r.data.results.map(
        (item) => '- [' + mdEscape(item.title) + '](' + item.url + ')' + (item.description ? ': ' + mdEscape(item.description) : '')
      );
      return text(lines.join('\\n'));
    },
    get_page: async ({ uri }) => {
      const url = new URL(CFG.pageUrl, location.origin);
      url.searchParams.set('uri', uri);
      const r = await fetchTool(url);
      if (!r.ok) {
        return text('No page is available for URI "' + uri + '".');
      }
      return text(r.data.markdown || '');
    },
    list_sections: async () => {
      const r = await fetchTool(new URL(CFG.sectionsUrl, location.origin));
      if (!r.ok || !r.data.sections || r.data.sections.length === 0) {
        return text('No searchable sections are available.');
      }
      return text(r.data.sections.map((s) => '- ' + s.name).join('\\n'));
    },
    navigate_to: async ({ uri }) => {
      let target;
      try {
        target = new URL(uri, location.origin);
      } catch (e) {
        return text('Invalid URI: ' + uri);
      }
      if (target.origin !== location.origin) {
        return text('Refused to navigate to a different origin.');
      }
      // Defer the navigation so the tool result is delivered before the page
      // unloads; assigning synchronously tears down the call and the agent
      // sees a failed invocation instead of a result.
      setTimeout(() => location.assign(target.href), 50);
      return text('Navigating to ' + target.pathname);
    },
  };

  for (const tool of TOOLS) {
    const custom = customHandlers[tool.name];
    const execute = custom ? (input) => custom(input, helpers) : handlers[tool.name];
    if (!execute) {
      continue;
    }
    ctx.registerTool({
      name: tool.name,
      description: tool.description,
      inputSchema: tool.inputSchema,
      execute,
    });
  }
})();
JS;
    }

    /**
     * The native tools, changed by `RegisterWebMcpToolsEvent` listeners. Tools
     * without a name are dropped, and the last tool of a name wins, so
     * appended tools can replace native ones.
     *
     * @return array<int, array{name: string, description?: string, inputSchema?: array<string, mixed>, handler?: string}>
     */
    public function getTools(): array
    {
        $tools = $this->getToolDefinitions();

        if (Event::hasListeners(RegisterWebMcpToolsEvent::class)) {
            event($event = new RegisterWebMcpToolsEvent($tools));
            $tools = $event->tools;
        }

        return collect($tools)
            ->filter(fn ($tool) => is_string($tool['name'] ?? null) && $tool['name'] !== '')
            ->keyBy('name')
            ->values()
            ->all();
    }

    /**
     * The native WebMCP tool descriptors (name, description, JSON Schema
     * input); only read-only tools are exposed, plus a client-side navigation
     * tool. Use `getTools()` for the final, event-extended tool set.
     *
     * @return array<int, array{name: string, description: string, inputSchema: array<string, mixed>}>
     */
    public function getToolDefinitions(): array
    {
        return [
            [
                'name' => 'search_content',
                'description' => 'Search this website\'s content. Returns a list of matching pages with their title, description and URL.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => [
                            'type' => 'string',
                            'description' => 'The search keywords.',
                        ],
                        'limit' => [
                            'type' => 'integer',
                            'description' => 'Maximum number of results to return (1-'.self::MAX_SEARCH_LIMIT.').',
                            'default' => self::DEFAULT_SEARCH_LIMIT,
                            'minimum' => 1,
                            'maximum' => self::MAX_SEARCH_LIMIT,
                        ],
                    ],
                    'required' => ['query'],
                ],
            ],
            [
                'name' => 'get_page',
                'description' => 'Fetch the full Markdown content of a single page on this website, identified by its URI (path).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'uri' => [
                            'type' => 'string',
                            'description' => 'The page URI/path, e.g. "news/my-article".',
                        ],
                    ],
                    'required' => ['uri'],
                ],
            ],
            [
                'name' => 'list_sections',
                'description' => 'List the content sections of this website that can be searched.',
                'inputSchema' => [
                    'type' => 'object',
                ],
            ],
            [
                'name' => 'navigate_to',
                'description' => 'Navigate the browser to a page on this website, identified by its URI (path).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'uri' => [
                            'type' => 'string',
                            'description' => 'The page URI/path to navigate to, e.g. "about".',
                        ],
                    ],
                    'required' => ['uri'],
                ],
            ],
        ];
    }

    /**
     * Searches the servable pages of a site, best matches first.
     *
     * @return array<int, array{title: string, description: string, uri: string, url: string}>
     */
    public function search(string $query, int $siteId, int $limit = self::DEFAULT_SEARCH_LIMIT): array
    {
        $limit = max(1, min($limit, self::MAX_SEARCH_LIMIT));

        // Excluded pages are filtered out afterwards, so more are fetched.
        $fetch = min($limit * 2, self::MAX_SEARCH_LIMIT);

        return collect($this->markdown->getServableContentSettings($siteId))
            ->groupBy('elementType')
            ->flatMap(fn ($settings, string $elementType) => $this->groups->for($elementType)
                ->query($settings->pluck('groupId')->all(), $siteId)
                ->search($query)
                ->orderBy('score')
                ->limit($fetch)
                ->all())
            ->sortByDesc(fn (ElementInterface $element) => $element->searchScore ?? 0)
            ->reject(fn (ElementInterface $element) => $element->uri === null || MarkdownService::isExcluded($element))
            ->take($limit)
            ->map(fn (ElementInterface $element) => [
                'title' => $this->metadata->title($element),
                'description' => $this->metadata->description($element),
                'uri' => $element->uri,
                'url' => $this->urls->forUri($element->uri, $siteId),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{name: string, type: string}>
     */
    public function getSections(int $siteId): array
    {
        return collect($this->markdown->getServableContentSettings($siteId))
            ->map(function (ContentSetting $setting) {
                $type = $this->groups->for($setting->elementType);

                return ['name' => $type->name($setting->groupId), 'type' => $type->handle()];
            })
            ->filter(fn (array $section) => $section['name'] !== null)
            ->values()
            ->all();
    }
}
