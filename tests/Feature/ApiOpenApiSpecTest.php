<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ApiCredential;
use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

/**
 * The OpenAPI spec is a promise to a stranger's engineers, so it is pinned
 * to the code in both directions:
 *
 *   spec → code: every path in the spec is a real, auth-gated route
 *                (an unauthenticated call gets the 401 our middleware owns);
 *   code → spec: every registered /api/v1 route appears in the spec, so a
 *                new endpoint cannot ship without a documentation update;
 *   shape:      a live package payload carries every field the spec's
 *                Package schema promises.
 *
 * The file lives at docs/api/openapi-v1.yaml.
 */
class ApiOpenApiSpecTest extends TestCase
{
    use RefreshDatabase;

    private const SPEC = __DIR__.'/../../docs/api/openapi-v1.yaml';

    /** Sample values for path parameters when proving a spec route is real. */
    private const SAMPLE_PARAMS = ['ref' => 'SPEC-CHECK-REF', 'customer_code' => 'C-0001'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
    }

    /** @return array<string, mixed> */
    private function spec(): array
    {
        return Yaml::parseFile(self::SPEC);
    }

    public function test_every_route_in_the_spec_is_real_and_auth_gated(): void
    {
        foreach ($this->spec()['paths'] as $path => $methods) {
            foreach (['get'] as $method) {
                $this->assertArrayHasKey($method, $methods, $method.' missing for '.$path);
            }

            $url = '/api/v1'.$path;
            foreach (self::SAMPLE_PARAMS as $name => $sample) {
                $url = str_replace('{'.$name.'}', $sample, $url);
            }

            $this->getJson($url)->assertStatus(401, 'spec route is missing or not auth-gated: '.$url);
        }
    }

    public function test_every_registered_v1_route_is_in_the_spec(): void
    {
        // Spec paths are relative to the /api/v1 server; route uris are not.
        $specPaths = array_map(fn (string $p): string => 'api/v1/'.ltrim($p, '/'), array_keys($this->spec()['paths']));

        foreach (app('router')->getRoutes() as $route) {
            $uri = $route->uri();

            if (! str_starts_with($uri, 'api/v1/')) {
                continue;
            }

            $this->assertContains($uri, $specPaths, 'registered route '.$uri.' is missing from the OpenAPI spec');
        }
    }

    public function test_a_live_package_payload_covers_the_spec_schema(): void
    {
        $company = Company::firstOrFail(); // the seeded demo company
        [, $plain] = ApiCredential::issue($company, 'Spec check', ['read:packages']);

        $item = $this->getJson('/api/v1/packages?per_page=1', ['Authorization' => 'Bearer '.$plain])
            ->assertOk()
            ->json('data.0');

        $properties = $this->spec()['components']['schemas']['Package']['properties'];

        foreach (array_keys($properties) as $field) {
            $this->assertArrayHasKey($field, $item, 'spec promises Package.'.$field.' but the API does not return it');
        }
    }

    public function test_the_spec_documents_every_v1_scope_as_a_grant(): void
    {
        $scopes = collect($this->spec()['paths'])
            ->flatMap(fn ($methods) => collect($methods)->pluck('x-scopes')->flatten())
            ->unique()
            ->sort()
            ->values();

        // Exactly the scope universe — so a new scope (write:packages or
        // whatever comes next) cannot ship without its documentation.
        $this->assertSame(collect(ApiCredential::SCOPES)->sort()->values()->all(), $scopes->all());
    }
}
