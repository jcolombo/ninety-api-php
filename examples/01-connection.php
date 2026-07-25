<?php

/**
 * Example 01: Connection Basics
 *
 * Demonstrates:
 * - Connecting with a Personal Access Token (singleton-per-token)
 * - Listing Teams (the API's only Teams endpoint)
 * - Fetching a User by ID
 * - Raw escape hatches (get/post/patch/delete/request)
 * - Disconnecting
 */

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Jcolombo\NinetyApiPhp\Ninety;

// --- Credentials ---
// Generate a token in Ninety: Settings → Developer Settings
//   export NINETY_ACCESS_TOKEN="your-personal-access-token"
$token = getenv('NINETY_ACCESS_TOKEN') ?: 'your-personal-access-token';

// 1. Connect (returns the same instance for the same token)
$ninety = Ninety::connect($token);
echo "Connected: {$ninety->connectionName()}\n";
echo "API URL: {$ninety->getUrl()}\n\n";

// 2. List Teams — GET /teams (bare array of {id, name})
$teams = $ninety->teams()->fetch();
echo count($teams) . " team(s):\n";
foreach ($teams as $team) {
    echo "  - {$team->id}: {$team->name}\n";
}

// 3. Fetch a User by ID — GET /users/{id} (the only Users endpoint)
//    Replace with a real user ID from your account (e.g. an Issue's userId).
$userId = getenv('NINETY_USER_ID') ?: null;
if ($userId !== null) {
    $user = $ninety->users()->fetch($userId);
    echo "\nUser: {$user->firstName} {$user->lastName} <{$user->primaryEmail}>\n";
}

// 4. Raw escape hatch — same pipeline (rate limit, cache, errors), no typing
$rawTeams = $ninety->get('teams');
echo "\nRaw GET /teams returned " . count($rawTeams ?? []) . " team(s)\n";

// Full response metadata when you need status/headers/timing:
$response = $ninety->request('GET', 'teams');
echo 'Status: ' . $response->responseCode
    . ' in ' . round($response->responseTime * 1000) . "ms\n";

// 5. Disconnect (drops the cached connection for this token)
Ninety::disconnect($token);
echo "\nDisconnected.\n";
