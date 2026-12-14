<?php
declare(strict_types=1);

require_once __DIR__ . '/api-v1.php';

/**
 * Read-only Model Context Protocol tools for the public MirrorHub catalogue.
 * No administrative operations or user-controlled network requests are exposed.
 */
function mirrorhubMcpTools(): array
{
    $pagination = [
        'page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10000, 'default' => 1],
        'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20],
    ];
    return [
        [
            'name' => 'list_mirrors',
            'description' => 'Search and paginate active software mirrors. Provider filters use the provider-category relationship, not mirror URLs.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'q' => ['type' => 'string', 'maxLength' => 120],
                    'category' => ['type' => 'string', 'maxLength' => 120],
                    'category_id' => ['type' => 'integer', 'minimum' => 1],
                    'provider_id' => ['type' => 'integer', 'minimum' => 1],
                    'protocol' => ['type' => 'string', 'enum' => ['https', 'http', 'ftp', 'rsync', 'custom']],
                    'http_status' => ['type' => 'string', 'enum' => ['up', 'slow', 'down', 'unknown']],
                    'repository_health' => ['type' => 'string', 'enum' => ['healthy', 'stale', 'invalid', 'error', 'unknown', 'not_configured']],
                    ...$pagination,
                ],
                'additionalProperties' => false,
            ],
        ],
        [
            'name' => 'get_mirror',
            'description' => 'Read one active mirror and its stored HTTP and repository-metadata status.',
            'inputSchema' => ['type' => 'object', 'properties' => ['slug' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120]], 'required' => ['slug'], 'additionalProperties' => false],
        ],
        [
            'name' => 'list_categories',
            'description' => 'List software and provider categories, optionally filtering by type or parent category.',
            'inputSchema' => ['type' => 'object', 'properties' => ['type' => ['type' => 'string', 'enum' => ['software', 'provider']], 'parent_id' => ['type' => 'integer', 'minimum' => 0], ...$pagination], 'additionalProperties' => false],
        ],
        [
            'name' => 'list_providers',
            'description' => 'List provider categories, their Base URLs and active mirror counts.',
            'inputSchema' => ['type' => 'object', 'properties' => ['parent_id' => ['type' => 'integer', 'minimum' => 0], ...$pagination], 'additionalProperties' => false],
        ],
        [
            'name' => 'get_provider',
            'description' => 'Read one provider category, its Base URL and assigned active-mirror count.',
            'inputSchema' => ['type' => 'object', 'properties' => ['slug' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120]], 'required' => ['slug'], 'additionalProperties' => false],
        ],
        [
            'name' => 'get_status',
            'description' => 'Read the public monitoring summary and active mirrors. An optional provider_id scopes the result to that provider.',
            'inputSchema' => ['type' => 'object', 'properties' => ['provider_id' => ['type' => 'integer', 'minimum' => 1], ...$pagination], 'additionalProperties' => false],
        ],
        [
            'name' => 'search_guides',
            'description' => 'Search published Markdown documentation by title, excerpt or body, optionally scoped to a category slug.',
            'inputSchema' => ['type' => 'object', 'properties' => ['query' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 120], 'category_slug' => ['type' => 'string', 'maxLength' => 120], 'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 10]], 'required' => ['query'], 'additionalProperties' => false],
        ],
        [
            'name' => 'get_guide',
            'description' => 'Read a published documentation article, including its Markdown body and associated software/provider category.',
            'inputSchema' => ['type' => 'object', 'properties' => ['slug' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 190]], 'required' => ['slug'], 'additionalProperties' => false],
        ],
    ];
}

function mirrorhubMcpNormalizeOrigin(string $value, bool $allowPath = false): ?string
{
    $parts = parse_url(trim($value));
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return null;
    }
    if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
        return null;
    }
    if (!$allowPath && isset($parts['path']) && $parts['path'] !== '' && $parts['path'] !== '/') {
        return null;
    }
    $scheme = strtolower((string)$parts['scheme']);
    if (!in_array($scheme, ['http', 'https'], true)) {
        return null;
    }
    $host = strtolower((string)$parts['host']);
    $port = isset($parts['port']) ? ':' . (int)$parts['port'] : '';
    return $scheme . '://' . $host . $port;
}

function mirrorhubMcpOriginIsAllowed(string $origin, string $siteUrl = ''): bool
{
    if (trim($origin) === '') {
        return true; // Native MCP clients normally omit Origin.
    }
    $normalized = mirrorhubMcpNormalizeOrigin($origin);
    if ($normalized === null) {
        return false;
    }
    $allowed = [];
    if ($siteUrl !== '') {
        $siteOrigin = mirrorhubMcpNormalizeOrigin($siteUrl, true);
        if ($siteOrigin !== null) {
            $allowed[] = $siteOrigin;
        }
    }
    $configured = getenv('MIRRORHUB_MCP_ALLOWED_ORIGINS');
    if (is_string($configured) && trim($configured) !== '') {
        foreach (explode(',', $configured) as $candidate) {
            $candidateOrigin = mirrorhubMcpNormalizeOrigin(trim($candidate));
            if ($candidateOrigin !== null) {
                $allowed[] = $candidateOrigin;
            }
        }
    }
    return in_array($normalized, array_unique($allowed), true);
}

function mirrorhubMcpJsonError($id, int $code, string $message, array $data = []): array
{
    $error = ['code' => $code, 'message' => $message];
    if ($data) {
        $error['data'] = $data;
    }
    return ['jsonrpc' => '2.0', 'id' => $id, 'error' => $error];
}

function mirrorhubMcpAddServerMeta(array $response, string $protocolVersion): array
{
    if ($protocolVersion === '2026-07-28' && isset($response['result']) && is_array($response['result'])) {
        $meta = is_array($response['result']['_meta'] ?? null) ? $response['result']['_meta'] : [];
        $meta['io.modelcontextprotocol/serverInfo'] = ['name' => 'MirrorHub MCP Server', 'version' => '1.0.0'];
        $response['result']['_meta'] = $meta;
    }
    return $response;
}

function mirrorhubMcpToolResult($data, bool $isError = false): array
{
    $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if (!is_string($encoded)) {
        $encoded = '{"error":"serialization_failed"}';
    }
    $result = ['content' => [['type' => 'text', 'text' => $encoded]]];
    if ($isError) {
        $result['isError'] = true;
    } else {
        $result['structuredContent'] = $data;
    }
    return $result;
}

function mirrorhubMcpGetMirror(PDO $pdo, string $slug): ?array
{
    $sql = "SELECT m.id,m.name_fa,m.name_en,m.slug,m.url,m.protocol,m.description,
        COALESCE(ms.status,'unknown') http_status,ms.last_checked_at last_http_checked_at,
        ms.last_response_ms,ms.last_http_code,ms.uptime_percent,
        COALESCE(rh.profile,'http_only') repository_health_profile,
        COALESCE(rh.status,'not_configured') repository_health_status,
        rh.last_checked_at repository_health_checked_at,rh.metadata_date repository_metadata_date,
        rh.age_seconds repository_age_seconds,rh.message repository_health_message
        FROM mirrors m
        LEFT JOIN mirror_status ms ON ms.mirror_id=m.id
        LEFT JOIN mirror_repository_health rh ON rh.mirror_id=m.id
        WHERE m.slug=? AND m.status='active' LIMIT 1";
    $statement = $pdo->prepare($sql);
    $statement->execute([$slug]);
    $row = $statement->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return null;
    }
    $id = (int)$row['id'];
    return mhApiMirror($row, getMirrorCategoryTagsMap($pdo, [$id]), getMirrorProtocolsMap($pdo, [$id]));
}

function mirrorhubMcpProviderSummary(PDO $pdo, int $providerId, array $globalSummary): array
{
    $provider = $pdo->prepare("SELECT base_url FROM categories WHERE id=? AND type='provider' LIMIT 1");
    $provider->execute([$providerId]);
    $baseUrl = $provider->fetchColumn();
    if (!is_string($baseUrl) || trim($baseUrl) === '' || !categoryBaseUrlIsValid($baseUrl)) {
        throw new InvalidArgumentException('Invalid provider_id.');
    }
    $statement = $pdo->prepare("SELECT COUNT(DISTINCT m.id) mirrors,
        SUM(CASE WHEN COALESCE(ms.status,'unknown')='up' THEN 1 ELSE 0 END) online,
        SUM(CASE WHEN COALESCE(ms.status,'unknown')='slow' THEN 1 ELSE 0 END) slow,
        SUM(CASE WHEN COALESCE(ms.status,'unknown')='down' THEN 1 ELSE 0 END) offline,
        SUM(CASE WHEN COALESCE(ms.status,'unknown') NOT IN ('up','slow','down') THEN 1 ELSE 0 END) unknown,
        AVG(ms.last_response_ms) average_response_ms,AVG(ms.uptime_percent) uptime_percent
        FROM mirrors m
        INNER JOIN mirror_categories mc ON mc.mirror_id=m.id AND mc.category_id=?
        INNER JOIN categories c ON c.id=mc.category_id AND c.type='provider'
        LEFT JOIN mirror_status ms ON ms.mirror_id=m.id
        WHERE m.status='active'");
    $statement->execute([$providerId]);
    $row = $statement->fetch(PDO::FETCH_ASSOC) ?: [];
    return [
        'monitored_mirrors' => (int)($row['mirrors'] ?? 0),
        'online' => (int)($row['online'] ?? 0),
        'slow' => (int)($row['slow'] ?? 0),
        'offline' => (int)($row['offline'] ?? 0),
        'unknown' => (int)($row['unknown'] ?? 0),
        'average_response_ms' => isset($row['average_response_ms']) ? (int)round((float)$row['average_response_ms']) : null,
        'uptime_percent_30d' => isset($row['uptime_percent']) ? (float)$row['uptime_percent'] : null,
        'last_monitor_cycle_at' => $globalSummary['last_run_at'] ?? null,
    ];
}

function mirrorhubMcpCallTool(PDO $pdo, string $name, array $arguments): array
{
    try {
        switch ($name) {
            case 'list_mirrors':
                return mirrorhubMcpToolResult(mhApiListMirrors($pdo, $arguments));
            case 'get_mirror':
                $slug = mhApiText($arguments['slug'] ?? '', 120);
                if ($slug === '') {
                    return mirrorhubMcpToolResult(['error' => 'slug_required'], true);
                }
                $mirror = mirrorhubMcpGetMirror($pdo, $slug);
                return mirrorhubMcpToolResult($mirror ?? ['error' => 'mirror_not_found'], $mirror === null);
            case 'list_categories':
                return mirrorhubMcpToolResult(mhApiCategories($pdo, $arguments));
            case 'list_providers':
                $providerArguments = $arguments;
                $providerArguments['type'] = 'provider';
                return mirrorhubMcpToolResult(mhApiCategories($pdo, $providerArguments));
            case 'get_provider':
                $slug = mhApiText($arguments['slug'] ?? '', 120);
                if ($slug === '') {
                    return mirrorhubMcpToolResult(['error' => 'slug_required'], true);
                }
                $statement = $pdo->prepare("SELECT c.id,c.name,c.slug,c.description,c.base_url,c.parent_id,p.name parent_name,p.slug parent_slug,
                    (SELECT COUNT(DISTINCT mc.mirror_id) FROM mirror_categories mc JOIN mirrors m ON m.id=mc.mirror_id WHERE mc.category_id=c.id AND m.status='active') active_mirrors
                    FROM categories c LEFT JOIN categories p ON p.id=c.parent_id WHERE c.slug=? AND c.type='provider' LIMIT 1");
                $statement->execute([$slug]);
                $provider = $statement->fetch(PDO::FETCH_ASSOC);
                if (!$provider) {
                    return mirrorhubMcpToolResult(['error' => 'provider_not_found'], true);
                }
                $provider['id'] = (int)$provider['id'];
                $provider['active_mirrors'] = (int)$provider['active_mirrors'];
                $provider['parent_id'] = $provider['parent_id'] !== null ? (int)$provider['parent_id'] : null;
                return mirrorhubMcpToolResult($provider);
            case 'get_status':
                $global = monitorStatusSummary($pdo);
                $providerId = $arguments['provider_id'] ?? null;
                if ($providerId !== null && $providerId !== '') {
                    $parsedId = filter_var($providerId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                    if ($parsedId === false) {
                        return mirrorhubMcpToolResult(['error' => 'invalid_provider_id'], true);
                    }
                    $summary = mirrorhubMcpProviderSummary($pdo, (int)$parsedId, $global);
                    $list = mhApiListMirrors($pdo, $arguments, true);
                } else {
                    $summary = [
                        'monitored_mirrors' => (int)($global['mirrors'] ?? 0),
                        'online' => (int)($global['up'] ?? 0),
                        'slow' => (int)($global['slow'] ?? 0),
                        'offline' => (int)($global['down'] ?? 0),
                        'unknown' => (int)($global['unknown'] ?? 0),
                        'uptime_percent_30d' => isset($global['uptime_percent']) ? (float)$global['uptime_percent'] : null,
                        'last_monitor_cycle_at' => $global['last_run_at'] ?? null,
                    ];
                    $list = mhApiListMirrors($pdo, $arguments, true);
                }
                return mirrorhubMcpToolResult(['summary' => $summary, 'mirrors' => $list['items'], 'meta' => $list['meta']]);
            case 'search_guides':
                $query = mhApiText($arguments['query'] ?? '', 120);
                $queryLength = function_exists('mb_strlen') ? mb_strlen($query, 'UTF-8') : strlen($query);
                if ($queryLength < 2) {
                    return mirrorhubMcpToolResult(['error' => 'query_too_short'], true);
                }
                $like = '%' . $query . '%';
                $where = ["a.status='published'", '(a.title LIKE ? OR a.excerpt LIKE ? OR a.body_markdown LIKE ?)'];
                $params = [$like, $like, $like];
                $categorySlug = mhApiText($arguments['category_slug'] ?? '', 120);
                if ($categorySlug !== '') {
                    $where[] = 'c.slug=?';
                    $params[] = $categorySlug;
                }
                $limit = max(1, min(50, (int)($arguments['per_page'] ?? 10)));
                $statement = $pdo->prepare("SELECT a.title,a.slug,a.excerpt,a.published_at,a.updated_at,c.name category_name,c.slug category_slug,c.type category_type
                    FROM cms_articles a LEFT JOIN categories c ON c.id=a.category_id
                    WHERE " . implode(' AND ', $where) . " ORDER BY COALESCE(a.published_at,a.created_at) DESC,a.id DESC LIMIT " . $limit);
                $statement->execute($params);
                return mirrorhubMcpToolResult(['items' => $statement->fetchAll(PDO::FETCH_ASSOC), 'meta' => ['per_page' => $limit]]);
            case 'get_guide':
                $slug = mhApiText($arguments['slug'] ?? '', 190);
                if ($slug === '') {
                    return mirrorhubMcpToolResult(['error' => 'slug_required'], true);
                }
                $statement = $pdo->prepare("SELECT a.title,a.slug,a.excerpt,a.body_markdown,a.seo_title,a.seo_description,a.published_at,a.updated_at,
                    c.name category_name,c.slug category_slug,c.type category_type
                    FROM cms_articles a LEFT JOIN categories c ON c.id=a.category_id
                    WHERE a.slug=? AND a.status='published' LIMIT 1");
                $statement->execute([$slug]);
                $article = $statement->fetch(PDO::FETCH_ASSOC);
                return mirrorhubMcpToolResult($article ?: ['error' => 'guide_not_found'], !$article);
            default:
                return mirrorhubMcpToolResult(['error' => 'unknown_tool'], true);
        }
    } catch (InvalidArgumentException $error) {
        return mirrorhubMcpToolResult(['error' => 'invalid_arguments'], true);
    } catch (Throwable $error) {
        error_log('MirrorHub MCP: tool execution failed for ' . preg_replace('/[^a-z0-9_-]/i', '', $name));
        return mirrorhubMcpToolResult(['error' => 'internal_error'], true);
    }
}

function mirrorhubMcpDispatch(?PDO $pdo, array $request, string $protocolVersion = '2025-11-25'): array
{
    $id = $request['id'] ?? null;
    $method = (string)($request['method'] ?? '');
    $params = is_array($request['params'] ?? null) ? $request['params'] : [];

    if ($protocolVersion === '2026-07-28') {
        if (!isset($params['_meta']['io.modelcontextprotocol/protocolVersion']) || $params['_meta']['io.modelcontextprotocol/protocolVersion'] !== $protocolVersion || !array_key_exists('io.modelcontextprotocol/clientCapabilities', $params['_meta'])) {
            return mirrorhubMcpJsonError($id, -32600, 'Modern MCP requests require a matching per-request metadata envelope.');
        }
        if ($method === 'server/discover') {
            $response = ['jsonrpc' => '2.0', 'id' => $id, 'result' => [
                'supportedVersions' => ['2026-07-28', '2025-11-25', '2025-06-18', '2025-03-26'],
                'capabilities' => [
                    'tools' => ['listChanged' => false],
                    'resources' => ['subscribe' => false, 'listChanged' => false],
                ],
                'instructions' => 'Read-only tools for public mirrors, providers, monitoring status and published software documentation. Administrative operations are not available.',
            ]];
            return mirrorhubMcpAddServerMeta($response, $protocolVersion);
        }
    }

    switch ($method) {
        case 'initialize':
            $requested = (string)($params['protocolVersion'] ?? '2025-03-26');
            $legacyVersions = ['2025-11-25', '2025-06-18', '2025-03-26'];
            $negotiated = in_array($requested, $legacyVersions, true) ? $requested : '2025-11-25';
            return [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'protocolVersion' => $negotiated,
                    'capabilities' => [
                        'tools' => ['listChanged' => false],
                        'resources' => ['subscribe' => false, 'listChanged' => false],
                    ],
                    'serverInfo' => ['name' => 'MirrorHub MCP Server', 'version' => '1.0.0'],
                    'instructions' => 'Read-only tools for discovering public mirrors, providers, status and published documentation.',
                ],
            ];
        case 'ping':
            return ['jsonrpc' => '2.0', 'id' => $id, 'result' => (object)[]];
        case 'tools/list':
            $response = ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['tools' => mirrorhubMcpTools()]];
            return mirrorhubMcpAddServerMeta($response, $protocolVersion);
        case 'tools/call':
            if (!$pdo instanceof PDO) {
                return mirrorhubMcpJsonError($id, -32603, 'Database is unavailable.');
            }
            $name = mhApiText($params['name'] ?? '', 80);
            $arguments = $params['arguments'] ?? [];
            if (!is_array($arguments)) {
                return mirrorhubMcpJsonError($id, -32602, 'Tool arguments must be an object.');
            }
            $response = ['jsonrpc' => '2.0', 'id' => $id, 'result' => mirrorhubMcpCallTool($pdo, $name, $arguments)];
            return mirrorhubMcpAddServerMeta($response, $protocolVersion);
        case 'resources/list':
            $response = ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['resources' => [[
                'uri' => 'mirrorhub://overview',
                'name' => 'MirrorHub overview',
                'description' => 'Overview of the public catalogue, REST API, provider listing and documentation.',
                'mimeType' => 'text/markdown',
            ]]]];
            return mirrorhubMcpAddServerMeta($response, $protocolVersion);
        case 'resources/read':
            if (!defined('SITE_URL')) {
                return mirrorhubMcpJsonError($id, -32603, 'Server configuration is unavailable.');
            }
            $uri = (string)($params['uri'] ?? '');
            if ($uri !== 'mirrorhub://overview') {
                return mirrorhubMcpJsonError($id, -32602, 'Unknown resource URI.');
            }
            $base = rtrim((string)SITE_URL, '/');
            $text = "# MirrorHub\n\nPublic catalogue of software mirrors, providers and published documentation.\n\n"
                . "REST API: " . $base . "/api/v1/\n"
                . "Documentation: " . $base . "/guides/\n"
                . "Provider listing: " . $base . "/providers/\n";
            $response = ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['contents' => [[
                'uri' => $uri,
                'mimeType' => 'text/markdown',
                'text' => $text,
            ]]]];
            return mirrorhubMcpAddServerMeta($response, $protocolVersion);
        default:
            return mirrorhubMcpJsonError($id, -32601, 'Method not found.');
    }
}

function mirrorhubMcpHandle(PDO $pdo): void
{
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    $siteUrl = defined('SITE_URL') ? (string)SITE_URL : '';
    if (!mirrorhubMcpOriginIsAllowed($origin, $siteUrl)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'origin_not_allowed'], JSON_UNESCAPED_UNICODE);
        return;
    }
    if ($origin !== '') {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
    }
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Accept, MCP-Protocol-Version, Mcp-Method, Mcp-Name');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');

    if ($method === 'OPTIONS') {
        http_response_code(204);
        return;
    }
    if ($method !== 'POST') {
        http_response_code(405);
        header('Allow: POST, OPTIONS');
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'method_not_allowed'], JSON_UNESCAPED_UNICODE);
        return;
    }
    $contentType = strtolower(trim(explode(';', (string)($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
    if ($contentType !== 'application/json') {
        http_response_code(415);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'application_json_required'], JSON_UNESCAPED_UNICODE);
        return;
    }
    $raw = file_get_contents('php://input', false, null, 0, 262145);
    if (!is_string($raw) || trim($raw) === '') {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(mirrorhubMcpJsonError(null, -32700, 'Empty JSON body.'), JSON_UNESCAPED_UNICODE);
        return;
    }
    if (strlen($raw) > 262144) {
        http_response_code(413);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(mirrorhubMcpJsonError(null, -32600, 'Request body is too large.'), JSON_UNESCAPED_UNICODE);
        return;
    }
    $trimmed = ltrim($raw);
    $request = json_decode($raw, true);
    if (!is_array($request) || json_last_error() !== JSON_ERROR_NONE || $trimmed === '' || $trimmed[0] !== '{' || ($request['jsonrpc'] ?? '') !== '2.0' || !is_string($request['method'] ?? null)) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(mirrorhubMcpJsonError(null, -32600, 'Invalid JSON-RPC request.'), JSON_UNESCAPED_UNICODE);
        return;
    }
    $rpcMethod = $request['method'];
    $params = is_array($request['params'] ?? null) ? $request['params'] : [];
    $protocolHeader = trim((string)($_SERVER['HTTP_MCP_PROTOCOL_VERSION'] ?? ''));
    $bodyVersion = (string)($params['_meta']['io.modelcontextprotocol/protocolVersion'] ?? '');
    $methodHeader = trim((string)($_SERVER['HTTP_MCP_METHOD'] ?? ''));
    $isModern = $protocolHeader === '2026-07-28' || $bodyVersion === '2026-07-28' || $methodHeader !== '';

    if ($isModern) {
        $nameHeader = trim((string)($_SERVER['HTTP_MCP_NAME'] ?? ''));
        $expectedName = '';
        if ($rpcMethod === 'tools/call') {
            $expectedName = (string)($params['name'] ?? '');
        } elseif ($rpcMethod === 'resources/read') {
            $expectedName = (string)($params['uri'] ?? '');
        }
        if (
            $protocolHeader !== '2026-07-28'
            || $bodyVersion !== $protocolHeader
            || $methodHeader !== $rpcMethod
            || ($expectedName !== '' && $nameHeader !== $expectedName)
            || ($rpcMethod === 'tools/call' && $expectedName === '')
            || ($rpcMethod === 'resources/read' && $expectedName === '')
        ) {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(mirrorhubMcpJsonError($request['id'] ?? null, -32020, 'MCP request metadata does not match HTTP headers.'), JSON_UNESCAPED_UNICODE);
            return;
        }
    } elseif ($protocolHeader !== '' && !in_array($protocolHeader, ['2025-11-25', '2025-06-18', '2025-03-26'], true)) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(mirrorhubMcpJsonError($request['id'] ?? null, -32042, 'Unsupported MCP protocol version.', ['supported' => ['2026-07-28', '2025-11-25', '2025-06-18', '2025-03-26']]), JSON_UNESCAPED_UNICODE);
        return;
    }

    // JSON-RPC notifications are accepted without a body response.
    if (!array_key_exists('id', $request)) {
        http_response_code(202);
        return;
    }
    $version = $isModern ? '2026-07-28' : ($protocolHeader !== '' ? $protocolHeader : (string)($params['protocolVersion'] ?? '2025-11-25'));
    $response = mirrorhubMcpDispatch($pdo, $request, $version);
    if (($response['error']['code'] ?? null) === -32601) {
        http_response_code(404);
    } else {
        http_response_code(200);
    }
    header('Content-Type: application/json; charset=utf-8');
    $responseVersion = $version === '2026-07-28'
        ? $version
        : ($rpcMethod === 'initialize' ? (string)($response['result']['protocolVersion'] ?? $version) : $version);
    header('MCP-Protocol-Version: ' . $responseVersion);
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
}
