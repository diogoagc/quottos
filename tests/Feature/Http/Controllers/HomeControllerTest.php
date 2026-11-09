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
                    'api' => url('api/v1'),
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

    it('keeps the API docs at their address', function () {
        $this->get('/docs/api')->assertOk();
        $this->getJson('/docs/api.json')->assertOk()->assertJsonPath('info.title', 'Quottos API');
    });
});
