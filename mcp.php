<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/monitoring.php';
require_once __DIR__ . '/includes/cms.php';
require_once __DIR__ . '/includes/mcp.php';

ensureCategoryBaseUrlSchema($pdo);
ensureCmsSchema($pdo);
mirrorhubMcpHandle($pdo);
