<?php

namespace Tests\Unit\StaticChecks;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The BantuKasir ingress on the shared proxy (D-146; ENVIRONMENTS ENV-06,
 * ENV-22 to ENV-24; OPERATIONS_RUNBOOK RB-14). The templates of
 * scripts/operations/ingress are JSON, which Traefik's file provider reads as
 * YAML. They hold no hostname, address, range or credential, only
 * placeholders that the operator fills on the server. The real templates
 * keep every rule: only BantuKasir's names; every HTTPS router with the one
 * TLS option of Cloudflare's authenticated origin pulls; the Cloudflare
 * allow-list first on every router; the access gate on every staging route
 * except exactly GET and HEAD /up, which is noindex and no-store; the
 * fallback routers above Coolify's own and below the main ones, serving no
 * application. Copies with one rule broken are refused.
 */
final class IngressTemplatesTest extends TestCase
{
    private const string FOLDER = __DIR__.'/../../../scripts/operations/ingress/';

    private const string ALLOWLIST = 'bantukasir-cf-allowlist';

    private const string NOINDEX = 'bantukasir-noindex';

    private const string NO_STORE = 'bantukasir-no-store';

    private const string REDIRECT = 'bantukasir-https-redirect';

    private const string AUTH = 'bantukasir-staging-auth';

    private const string HEALTH_ROUTER = 'bantukasir-staging-up';

    private const string HEALTH_RULE = 'Host(`<STAGING_HOSTNAME>`) && Path(`/up`) && (Method(`GET`) || Method(`HEAD`))';

    private const string STAGING_HOST = 'Host(`<STAGING_HOSTNAME>`)';

    private const string PRODUCTION_HOST = 'Host(`<PRODUCTION_HOSTNAME>`)';

    private const string NO_APPLICATION = 'noop@internal';

    /** Coolify's own routers take the length of their rule as priority, far below this. */
    private const int COOLIFY_CEILING = 1000;

    private const array ROUTERS = [
        'bantukasir-production-closed',
        'bantukasir-production-http',
        'bantukasir-production-main',
        'bantukasir-staging-closed',
        'bantukasir-staging-http',
        'bantukasir-staging-main',
        'bantukasir-staging-up',
    ];

    public function test_the_templates_keep_every_rule_of_the_ingress(): void
    {
        $this->assertSame([], self::violations(self::templates()));
    }

    #[DataProvider('brokenRules')]
    public function test_a_template_that_breaks_a_rule_is_refused(string $file, string $search, string $replace, string $violation): void
    {
        $violations = self::violations(self::templates($file, $search, $replace));

        $this->assertStringContainsString($violation, implode("\n", $violations));
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function brokenRules(): iterable
    {
        yield 'another TLS option on production' => [
            'production', '"options": "bantukasir-aop"', '"options": "default"',
            'bantukasir-production-main: an HTTPS router takes the TLS options bantukasir-aop alone',
        ];
        yield 'the health exception widened to a prefix' => [
            'staging', 'Path(`/up`)', 'PathPrefix(`/up`)',
            'bantukasir-staging-up: the exception is exactly GET and HEAD /up',
        ];
        yield 'the health exception for every method' => [
            'staging', ' && (Method(`GET`) || Method(`HEAD`))', '',
            'bantukasir-staging-up: the exception is exactly GET and HEAD /up',
        ];
        yield 'a staging router without the access gate' => [
            'staging', '"middlewares": ["bantukasir-staging-gate"],', '"middlewares": ["bantukasir-staging-health"],',
            'bantukasir-staging-main: a staging route passes the access gate',
        ];
        yield 'the fallback below Coolify' => [
            'staging', '"priority": 9000,', '"priority": 10,',
            'bantukasir-staging-closed: the priority is above Coolify\'s routers',
        ];
        yield 'a credential in the template' => [
            'staging', '<STAGING_GATE_USER>:<STAGING_GATE_BCRYPT_HASH>', 'operator:not-a-placeholder',
            'bantukasir-staging-auth: the template holds no credential',
        ];
        yield 'the gate without the allow-list' => [
            'staging', '["bantukasir-cf-allowlist", "bantukasir-noindex", "bantukasir-staging-auth"]', '["bantukasir-noindex", "bantukasir-staging-auth"]',
            'bantukasir-staging-main: the Cloudflare allow-list comes first',
        ];
        yield 'a fallback that serves the application' => [
            'production', '"service": "noop@internal",', '"service": "<COOLIFY_PRODUCTION_HTTPS_SERVICE>@docker",',
            'bantukasir-production-closed: the fallback serves no application',
        ];
        yield 'the health route cached' => [
            'common', '"Cache-Control": "no-store"', '"Cache-Control": "max-age=60"',
            'bantukasir-no-store: the health answer is not cached',
        ];
    }

    /**
     * The three templates, decoded, with one replacement in one of them.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function templates(string $file = '', string $search = '', string $replace = ''): array
    {
        $templates = [];

        foreach (['common', 'staging', 'production'] as $name) {
            $text = file_get_contents(self::FOLDER.'bantukasir-ingress-'.$name.'.yaml');
            self::assertIsString($text);

            if ($name === $file) {
                self::assertStringContainsString($search, $text);
                $text = str_replace($search, $replace, $text);
            }

            $templates[$name] = self::map(json_decode($text, true, 512, JSON_THROW_ON_ERROR));
        }

        return $templates;
    }

    /**
     * @param  array<string, array<string, mixed>>  $templates
     * @return list<string>
     */
    private static function violations(array $templates): array
    {
        $violations = [];
        $middlewares = [];
        $routers = [];
        $options = [];

        foreach ($templates as $file => $template) {
            foreach (array_keys($template) as $key) {
                if (! in_array($key, ['http', 'tls'], true)) {
                    $violations[] = $file.': only http and tls at the top';
                }
            }

            $http = self::map($template['http'] ?? null);

            foreach (array_keys(self::map($http['services'] ?? null)) as $name) {
                $violations[] = $name.': no service of its own';
            }

            foreach (self::map($http['middlewares'] ?? null) as $name => $definition) {
                if (array_key_exists($name, $middlewares) || ! str_starts_with($name, 'bantukasir-')) {
                    $violations[] = $name.': a BantuKasir name, defined once';
                }
                $middlewares[$name] = self::map($definition);
            }

            foreach (self::map($http['routers'] ?? null) as $name => $definition) {
                if (array_key_exists($name, $routers)) {
                    $violations[] = $name.': defined once';
                }
                $routers[$name] = self::map($definition);
            }

            foreach (self::map(self::map($template['tls'] ?? null)['options'] ?? null) as $name => $definition) {
                $options[$name] = self::map($definition);
            }
        }

        $names = array_keys($routers);
        sort($names);
        if ($names !== self::ROUTERS) {
            $violations[] = 'the routers are exactly '.implode(', ', self::ROUTERS);
        }

        $aop = $options['bantukasir-aop'] ?? [];
        $client = self::map($aop['clientAuth'] ?? null);
        if (array_keys($options) !== ['bantukasir-aop']
            || ($aop['minVersion'] ?? null) !== 'VersionTLS12'
            || ($client['clientAuthType'] ?? null) !== 'RequireAndVerifyClientCert'
            || self::strings($client['caFiles'] ?? null) === []) {
            $violations[] = 'bantukasir-aop: one TLS option, TLS 1.2 at least, the client certificate required and verified';
        }

        $allowList = self::map(self::map($middlewares[self::ALLOWLIST] ?? null)['ipAllowList'] ?? null);
        if (array_keys($allowList) !== ['sourceRange'] || self::strings($allowList['sourceRange'] ?? null) !== ['<CLOUDFLARE_PUBLISHED_RANGES>']) {
            $violations[] = self::ALLOWLIST.': the published ranges are filled on the server (ENV-21)';
        }

        $auth = self::map(self::map($middlewares[self::AUTH] ?? null)['basicAuth'] ?? null);
        if (self::strings($auth['users'] ?? null) !== ['<STAGING_GATE_USER>:<STAGING_GATE_BCRYPT_HASH>']) {
            $violations[] = self::AUTH.': the template holds no credential';
        }
        if (($auth['removeHeader'] ?? null) !== true) {
            $violations[] = self::AUTH.': the application never receives the gate credential';
        }

        if (self::header($middlewares, self::NOINDEX, 'X-Robots-Tag') !== 'noindex') {
            $violations[] = self::NOINDEX.': X-Robots-Tag noindex';
        }
        if (self::header($middlewares, self::NO_STORE, 'Cache-Control') !== 'no-store') {
            $violations[] = self::NO_STORE.': the health answer is not cached';
        }

        foreach ($routers as $name => $router) {
            array_push($violations, ...self::routerViolations($name, $router, $middlewares));
        }

        foreach ([
            ['bantukasir-staging-up', 'bantukasir-staging-main'],
            ['bantukasir-staging-main', 'bantukasir-staging-closed'],
            ['bantukasir-production-main', 'bantukasir-production-closed'],
        ] as [$higher, $lower]) {
            if (self::priority($routers, $higher) <= self::priority($routers, $lower)) {
                $violations[] = $higher.': its priority is above '.$lower;
            }
        }

        if (self::service($routers, 'bantukasir-staging-up') !== self::service($routers, 'bantukasir-staging-main')) {
            $violations[] = 'bantukasir-staging-up: the same application as bantukasir-staging-main';
        }

        return $violations;
    }

    /**
     * @param  array<string, mixed>  $router
     * @param  array<string, array<string, mixed>>  $middlewares
     * @return list<string>
     */
    private static function routerViolations(string $name, array $router, array $middlewares): array
    {
        $violations = [];
        $rule = is_string($router['rule'] ?? null) ? $router['rule'] : '';
        $staging = str_starts_with($name, 'bantukasir-staging-');
        $host = $staging ? self::STAGING_HOST : self::PRODUCTION_HOST;
        $service = is_string($router['service'] ?? null) ? $router['service'] : '';
        $chain = self::expand(self::strings($router['middlewares'] ?? null), $middlewares);
        $priority = $router['priority'] ?? null;

        if (! str_starts_with($rule, $host)) {
            $violations[] = $name.': the rule names its own BantuKasir hostname';
        }
        if (! is_int($priority) || $priority <= self::COOLIFY_CEILING) {
            $violations[] = $name.': the priority is above Coolify\'s routers';
        }
        foreach ($chain as $middleware) {
            if (! array_key_exists($middleware, $middlewares)) {
                $violations[] = $name.': the middleware '.$middleware.' is defined here';
            }
        }
        if (($chain[0] ?? null) !== self::ALLOWLIST) {
            $violations[] = $name.': the Cloudflare allow-list comes first';
        }

        $fallback = str_ends_with($name, '-closed') || str_ends_with($name, '-http');
        if ($fallback && $service !== self::NO_APPLICATION) {
            $violations[] = $name.': the fallback serves no application';
        }
        if (! $fallback && preg_match('/^<COOLIFY_(STAGING|PRODUCTION)_HTTPS_SERVICE>@docker$/', $service) !== 1) {
            $violations[] = $name.': the application is Coolify\'s service of its environment';
        }

        $entryPoints = self::strings($router['entryPoints'] ?? null);

        if ($entryPoints === ['http']) {
            if (array_key_exists('tls', $router) || $rule !== $host || $chain !== [self::ALLOWLIST, self::REDIRECT]) {
                $violations[] = $name.': HTTP is the allow-list and the redirect to HTTPS alone';
            }

            return $violations;
        }

        if ($entryPoints !== ['https']) {
            $violations[] = $name.': one entry point, http or https';

            return $violations;
        }

        if (self::map($router['tls'] ?? null) !== ['options' => 'bantukasir-aop']) {
            $violations[] = $name.': an HTTPS router takes the TLS options bantukasir-aop alone';
        }

        if ($name === self::HEALTH_ROUTER) {
            if ($rule !== self::HEALTH_RULE || $chain !== [self::ALLOWLIST, self::NOINDEX, self::NO_STORE]) {
                $violations[] = $name.': the exception is exactly GET and HEAD /up, noindex and no-store';
            }

            return $violations;
        }

        if ($rule !== $host) {
            $violations[] = $name.': the router takes every path of its hostname';
        }
        if ($staging && (! in_array(self::AUTH, $chain, true) || ! in_array(self::NOINDEX, $chain, true))) {
            $violations[] = $name.': a staging route passes the access gate and answers noindex';
        }

        return $violations;
    }

    /**
     * @param  list<string>  $names
     * @param  array<string, array<string, mixed>>  $middlewares
     * @return list<string>
     */
    private static function expand(array $names, array $middlewares, int $depth = 0): array
    {
        $expanded = [];

        foreach ($names as $name) {
            $chain = self::map($middlewares[$name] ?? null)['chain'] ?? null;

            if ($chain === null || $depth > 4) {
                $expanded[] = $name;

                continue;
            }

            array_push($expanded, ...self::expand(self::strings(self::map($chain)['middlewares'] ?? null), $middlewares, $depth + 1));
        }

        return $expanded;
    }

    /**
     * @param  array<string, array<string, mixed>>  $middlewares
     */
    private static function header(array $middlewares, string $name, string $header): mixed
    {
        $headers = self::map(self::map($middlewares[$name] ?? null)['headers'] ?? null);

        return self::map($headers['customResponseHeaders'] ?? null)[$header] ?? null;
    }

    /**
     * @param  array<string, array<string, mixed>>  $routers
     */
    private static function priority(array $routers, string $name): int
    {
        $priority = $routers[$name]['priority'] ?? null;

        return is_int($priority) ? $priority : -1;
    }

    /**
     * @param  array<string, array<string, mixed>>  $routers
     */
    private static function service(array $routers, string $name): string
    {
        $service = $routers[$name]['service'] ?? null;

        return is_string($service) ? $service : '';
    }

    /**
     * @return array<string, mixed>
     */
    private static function map(mixed $value): array
    {
        $map = [];

        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $map[(string) $key] = $item;
            }
        }

        return $map;
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $value): array
    {
        $strings = [];

        if (is_array($value) && array_is_list($value)) {
            foreach ($value as $item) {
                if (is_string($item)) {
                    $strings[] = $item;
                }
            }
        }

        return $strings;
    }
}
