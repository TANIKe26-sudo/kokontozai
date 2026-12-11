<?php

namespace Tests\Feature;

use App\Services\OperationTokenService;
use Tests\Support\CreatesTestData;
use Tests\Support\DatabaseTestCase;
use Tests\Support\InteractsWithApiSession;

class PierBottlesTest extends DatabaseTestCase
{
    use CreatesTestData, InteractsWithApiSession;

    // POST /api/pier/bottles: 本人の反応済みや期限到達を除外し、最大4件を重複なしで返す。
    public function test_pier_returns_only_eligible_unique_bottles(): void
    {
        $viewer = $this->createUser();
        $author = $this->createUser();
        $eligible = $this->createBottle($author);
        $excluded = $this->createBottle($author);
        $this->recordReaction($viewer, $excluded, null);
        $decorated = $this->createBottle($author);
        $this->recordReaction($viewer, $decorated, 2);
        $this->createBottle($viewer);
        $this->createBottle($author, ['return_time' => now()]);

        $this->actingAsApiUser($viewer);
        $this->postJson('/api/pier/bottles')->assertOk()->assertJsonCount(1, 'bottles')
            ->assertJsonPath('bottles.0.bottle.uuid', $eligible->uuid)
            ->assertJsonStructure(['bottles' => [['bottle', 'open_token']]]);

        for ($index = 0; $index < 5; $index++) {
            $this->createBottle($author);
        }

        $rows = $this->postJson('/api/pier/bottles')->assertOk()->assertJsonCount(4, 'bottles')->json('bottles');
        $this->assertCount(4, array_unique(array_column(array_column($rows, 'bottle'), 'uuid')));
    }

    // 空のPOSTで、未認証は403、有効な権限は期限据え置きで再利用、消費後は再発行する。
    public function test_pier_handles_empty_results_and_open_token_lifecycle(): void
    {
        $this->freezeSecond();
        $route = '/api/pier/bottles';
        $viewer = $this->createUser();
        $author = $this->createUser();
        $denied = $this->postJson($route)->assertForbidden();
        $this->assertTrue($denied->headers->hasCacheControlDirective('no-store'));
        $this->actingAsApiUser($viewer);
        $this->postJson($route)->assertOk()->assertExactJson(['bottles' => []]);

        $bottle = $this->createBottle($author);
        $this->recordReaction($author, $bottle, null);
        $token = $this->postJson($route)->assertOk()->json('bottles.0.open_token');
        $issuedAt = now()->timestamp;
        $this->travel(1)->seconds();
        $this->postJson($route)->assertOk()->assertJsonPath('bottles.0.open_token', $token);
        $tokens = new OperationTokenService(request());
        $this->assertSame($issuedAt, $tokens->resolve('open', $token)['issued_at']);
        $tokens->consume('open', $token);
        $this->app['session']->driver()->save();
        $newToken = $this->postJson($route)->assertOk()->json('bottles.0.open_token');
        $this->assertNotSame($token, $newToken);
    }
}
