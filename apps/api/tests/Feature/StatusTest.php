<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

it('checks both dependencies', function () {
    $this->getJson('/api/v1/health')->assertOk()->assertExactJson([
        'data' => ['status' => 'ok', 'checks' => ['postgres' => true, 'redis' => true]],
    ]);
});

it('reports outages without exception details', function () {
    Redis::shouldReceive('ping')->andThrow(new RuntimeException('private'));
    $this->getJson('/api/v1/health')->assertStatus(503)
        ->assertJsonPath('data.checks.redis', false)->assertDontSee('private');
});

it('identifies the release', function () {
    $this->getJson('/api/v1/version')->assertOk()
        ->assertJsonPath('data.name', 'CineKU Production Studio')
        ->assertJsonPath('data.version', config('app.version'));
});

it('uses the studio database and role', function () {
    $db = DB::selectOne(<<<'SQL'
        SELECT current_database() AS db, current_user AS username,
               current_setting('TimeZone') AS timezone,
               pg_get_userbyid(datdba) AS owner,
               rolsuper OR rolcreatedb OR rolcreaterole AS elevated,
               has_database_privilege(current_user, 'cineku_engine', 'CONNECT') AS cross_access
        FROM pg_database JOIN pg_roles ON rolname = current_user
        WHERE datname = current_database()
        SQL);
    expect($db->db)->toBe('cineku_studio')->and($db->username)->toBe('cineku_app');
    expect($db->owner)->toBe($db->username)->and($db->timezone)->toBe('UTC');
    expect($db->elevated)->toBeFalse()->and($db->cross_access)->toBeFalse();
});

it('normalizes missing routes', function () {
    $this->getJson('/api/v1/unknown')->assertNotFound()->assertJsonPath('error.code', 'HTTP_404');
});
