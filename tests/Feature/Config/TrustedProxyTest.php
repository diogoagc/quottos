<?php

it('ignores the forwarded scheme when no proxy is trusted', function () {
    $response = $this->get(route('home'), ['X-Forwarded-Proto' => 'https']);

    $response->assertOk()->assertHeaderMissing('Strict-Transport-Security');
});

it('reads the scheme a trusted proxy forwards, so HTTPS behind it still gets HSTS', function () {
    config(['trustedproxy.proxies' => '*']);

    $response = $this->get(route('home'), ['X-Forwarded-Proto' => 'https']);

    $response->assertOk()->assertHeader('Strict-Transport-Security', 'max-age=31536000');
});
