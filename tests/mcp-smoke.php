<?php
declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/includes/mcp.php';
if (!defined('SITE_URL')) {
    define('SITE_URL', 'https://mirrorhub.example');
}

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$tools = mirrorhubMcpTools();
$names = array_column($tools, 'name');
$expected = ['list_mirrors', 'get_mirror', 'list_categories', 'list_providers', 'get_provider', 'get_status', 'search_guides', 'get_guide'];
$assert($names === $expected, 'MCP tool catalogue is incomplete or out of order.');
foreach ($tools as $tool) {
    $assert(($tool['inputSchema']['type'] ?? '') === 'object', 'Each MCP tool must expose an object input schema.');
    $assert(($tool['inputSchema']['additionalProperties'] ?? null) === false, 'Tool schemas must reject unknown properties.');
}
$assert(mirrorhubMcpOriginIsAllowed('https://mirrorhub.example', SITE_URL), 'The configured site Origin must be allowed.');
$assert(mirrorhubMcpOriginIsAllowed('', SITE_URL), 'Native MCP clients without Origin must be allowed.');
$assert(!mirrorhubMcpOriginIsAllowed('https://attacker.example', SITE_URL), 'Untrusted Origins must be rejected.');
$assert(!mirrorhubMcpOriginIsAllowed('javascript://mirrorhub.example', SITE_URL), 'Non-HTTP Origin schemes must be rejected.');
$assert(!mirrorhubMcpOriginIsAllowed('https://mirrorhub.example.evil.test', SITE_URL), 'Origin host suffix spoofing must be rejected.');

$modernMeta = [
    'io.modelcontextprotocol/protocolVersion' => '2026-07-28',
    'io.modelcontextprotocol/clientCapabilities' => [],
];
$discover = mirrorhubMcpDispatch(null, [
    'jsonrpc' => '2.0',
    'id' => 1,
    'method' => 'server/discover',
    'params' => ['_meta' => $modernMeta],
], '2026-07-28');
$assert(($discover['result']['supportedVersions'][0] ?? '') === '2026-07-28', 'Modern discovery must advertise the current MCP protocol version.');
$assert(($discover['result']['_meta']['io.modelcontextprotocol/serverInfo']['name'] ?? '') === 'MirrorHub MCP Server', 'Modern discovery must publish server identity in result metadata.');

$toolsList = mirrorhubMcpDispatch(null, [
    'jsonrpc' => '2.0',
    'id' => 2,
    'method' => 'tools/list',
    'params' => ['_meta' => $modernMeta],
], '2026-07-28');
$assert(count($toolsList['result']['tools'] ?? []) === count($expected), 'Modern tools/list must return all declared tools.');
$assert(($toolsList['result']['_meta']['io.modelcontextprotocol/serverInfo']['version'] ?? '') === '1.0.0', 'Modern results must carry server identity.');

$legacyInit = mirrorhubMcpDispatch(null, [
    'jsonrpc' => '2.0',
    'id' => 3,
    'method' => 'initialize',
    'params' => ['protocolVersion' => '2025-11-25', 'capabilities' => [], 'clientInfo' => ['name' => 'smoke-test', 'version' => '1.0']],
], '2025-11-25');
$assert(($legacyInit['result']['protocolVersion'] ?? '') === '2025-11-25', 'Legacy initialize handshake must remain supported.');

$resourceList = mirrorhubMcpDispatch(null, ['jsonrpc' => '2.0', 'id' => 4, 'method' => 'resources/list'], '2025-11-25');
$assert(($resourceList['result']['resources'][0]['uri'] ?? '') === 'mirrorhub://overview', 'The MirrorHub overview resource must be registered.');
$resourceRead = mirrorhubMcpDispatch(null, ['jsonrpc' => '2.0', 'id' => 5, 'method' => 'resources/read', 'params' => ['uri' => 'mirrorhub://overview']], '2025-11-25');
$assert(str_contains((string)($resourceRead['result']['contents'][0]['text'] ?? ''), '/api/v1/'), 'The overview resource must document the public API route.');

$unknown = mirrorhubMcpDispatch(null, ['jsonrpc' => '2.0', 'id' => 6, 'method' => 'method/does-not-exist'], '2025-11-25');
$assert(($unknown['error']['code'] ?? 0) === -32601, 'Unknown MCP methods must return method-not-found.');

if ($failures) {
    fwrite(STDERR, "MCP smoke tests failed:\n - " . implode("\n - ", $failures) . "\n");
    exit(1);
}
echo "MirrorHub MCP smoke tests passed.\n";
