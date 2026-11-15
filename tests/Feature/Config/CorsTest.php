<?php

/**
 * Load config/cors.php as if CORS_ALLOWED_ORIGINS held the given value, or wasn't set for null.
 *
 * The variable is restored afterwards, so a value in the developer's .env doesn't leak into other tests or vice versa.
 *
 * @return array<string, mixed>
 */
function loadCorsConfigWithAllowedOrigins(?string $allowedOrigins): array
{
    $putenvValue = getenv('CORS_ALLOWED_ORIGINS');
    $originalValue = $_SERVER['CORS_ALLOWED_ORIGINS'] ?? $_ENV['CORS_ALLOWED_ORIGINS'] ?? ($putenvValue === false ? null : $putenvValue);

    setCorsAllowedOrigins($allowedOrigins);

    try {
        return require config_path('cors.php');
    } finally {
        setCorsAllowedOrigins($originalValue);
    }
}

/**
 * Set or unset CORS_ALLOWED_ORIGINS in $_SERVER, $_ENV and getenv(), the three places env() reads from.
 */
function setCorsAllowedOrigins(?string $value): void
{
    if ($value === null) {
        unset($_SERVER['CORS_ALLOWED_ORIGINS'], $_ENV['CORS_ALLOWED_ORIGINS']);
        putenv('CORS_ALLOWED_ORIGINS');

        return;
    }

    $_SERVER['CORS_ALLOWED_ORIGINS'] = $_ENV['CORS_ALLOWED_ORIGINS'] = $value;
    putenv("CORS_ALLOWED_ORIGINS={$value}");
}

describe('allowed origins', function () {
    it('allows every origin when CORS_ALLOWED_ORIGINS is not set', function () {
        $config = loadCorsConfigWithAllowedOrigins(null);

        expect($config['allowed_origins'])->toBe(['*']);
    });

    it('reads a comma-separated list from CORS_ALLOWED_ORIGINS, without the spaces around the commas', function () {
        $config = loadCorsConfigWithAllowedOrigins('https://app.test, https://admin.app.test');

        expect($config['allowed_origins'])->toBe(['https://app.test', 'https://admin.app.test']);
    });
});

describe('preflight requests', function () {
    it('allows an origin from the list to call the API', function () {
        config(['cors.allowed_origins' => ['https://app.test']]);

        $response = $this->options(route('quotes.random'), [], [
            'Origin' => 'https://app.test',
            'Access-Control-Request-Method' => 'GET',
        ]);

        $response->assertNoContent()->assertHeader('Access-Control-Allow-Origin', 'https://app.test');
    });

    it('lets the browser remember the answer for an hour', function () {
        $response = $this->options(route('quotes.random'), [], [
            'Origin' => 'https://app.test',
            'Access-Control-Request-Method' => 'GET',
        ]);

        $response->assertNoContent()->assertHeader('Access-Control-Max-Age', '3600');
    });

    it('does not allow an origin missing from the list', function () {
        config(['cors.allowed_origins' => ['https://app.test']]);

        $response = $this->options(route('quotes.random'), [], [
            'Origin' => 'https://evil.test',
            'Access-Control-Request-Method' => 'GET',
        ]);

        expect($response->headers->get('Access-Control-Allow-Origin'))->not->toBe('https://evil.test');
    });

    it('does not allow an origin missing from a list of several', function () {
        config(['cors.allowed_origins' => ['https://app.test', 'https://admin.app.test']]);

        $response = $this->options(route('quotes.random'), [], [
            'Origin' => 'https://evil.test',
            'Access-Control-Request-Method' => 'GET',
        ]);

        $response->assertHeaderMissing('Access-Control-Allow-Origin');
    });
});
