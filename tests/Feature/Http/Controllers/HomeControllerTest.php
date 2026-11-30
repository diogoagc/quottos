<?php

describe('show', function () {
    it('describes the API as a JSON:API document, with where the API and its docs live', function () {
        $response = $this->get('/');

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.api+json')
            ->assertExactJson([
                'meta' => [
                    'name' => 'Quottos API',
                    'version' => 'v1',
                ],
                'links' => [
                    'self' => url('/'),
                    'api' => url('v1'),
                    'docs' => url('docs/api'),
                    'openapi' => url('docs/api.json'),
                ],
            ]);
    });

    it('starts no session and sets no cookie', function () {
        $response = $this->get('/');

        $response->assertOk();
        expect($response->headers->getCookies())->toBeEmpty();
    });

    it('documents the bearer token on login and registration', function () {
        $paths = $this->getJson('/docs/api.json')->assertOk()->json('paths');

        foreach (['/auth/login' => 200, '/auth/register' => 201] as $path => $status) {
            $schema = $paths[$path]['post']['responses'][$status]['content']['application/vnd.api+json']['schema'];

            expect($schema['required'])->toContain('data', 'meta')
                ->and($schema['properties']['meta']['required'])->toContain('token', 'token_type')
                ->and($schema['properties']['meta']['properties']['token']['type'])->toBe('string')
                ->and($schema['properties']['meta']['properties']['token_type']['enum'])->toBe(['Bearer']);
        }
    });

    it('keeps the API docs at their address', function () {
        $this->get('/docs/api')->assertOk();
        $this->getJson('/docs/api.json')->assertOk()->assertJsonPath('info.title', 'Quottos API');
    });
});
