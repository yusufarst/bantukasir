<?php

namespace Tests\Unit\Performance;

use PHPUnit\Framework\TestCase;
use Tests\Performance\TimeoutResolver;

/**
 * P-3's resolver of TASK-048 (R-4, D-161 Q-5; TECHNICAL_RULES section 9, TR-TIME-03): the effective value of
 * each timeout from the sections that the runner reads on the server — PHP-FPM's and nginx's configuration as
 * loaded, the runtime role's settings, the proxy's API, arguments, environment and static file, the
 * application's labels and BantuKasir's ingress files, then the proxy version's documented default; two
 * sources that disagree, an unknown version, an unparsed static file or an unreadable ingress give MISSING,
 * never a guess; and the relations of section 9 are checked on what was resolved.
 */
final class TimeoutResolverTest extends TestCase
{
    private const string FPM = "[03-Dec-2026 01:00:00] NOTICE: [global]\n[03-Dec-2026 01:00:00] NOTICE: \tprocess_control_timeout = 0s\n[03-Dec-2026 01:00:00] NOTICE: [www]\n[03-Dec-2026 01:00:00] NOTICE: \trequest_terminate_timeout = 60s\n[03-Dec-2026 01:00:00] NOTICE: [limit-check]\n[03-Dec-2026 01:00:00] NOTICE: \trequest_terminate_timeout = 3s\n";

    private const string NGINX = "nginx: the configuration file /etc/nginx/nginx.conf syntax is ok\n# configuration file /etc/nginx/nginx.conf:\nhttp {\n    client_header_timeout 60s;\n    client_body_timeout 60s;\n    send_timeout 60s;\n    keepalive_timeout 65s;\n}\n# configuration file /etc/nginx/bantukasir-front-controller.conf:\n# fastcgi_read_timeout 5s; a comment\nfastcgi_read_timeout 85s;\nfastcgi_send_timeout 85s;\n";

    private const string DB = "lock_timeout=5s\nstatement_timeout=10s\nidle_in_transaction_session_timeout=30s\ntransaction_timeout=30s\n";

    private const string INGRESS = '{"http": {"routers": {"main": {"rule": "Host(`redacted`)", "entryPoints": ["https"], "service": "app@docker", "tls": {"options": "bantukasir-aop"}}, "plain": {"rule": "Host(`redacted`)", "entryPoints": ["http"], "service": "noop@internal"}}}}';

    public function test_every_setting_resolves_from_its_source_or_the_documented_default_and_the_relations_hold(): void
    {
        $result = TimeoutResolver::resolve(self::input([
            'proxy-version' => "Version:      3.3.4\nCodename:     saintnectaire\n",
            'proxy-args' => "--entrypoints.https.address=:443\n",
            'ingress:bantukasir-ingress-staging.yaml' => self::INGRESS,
        ]));
        $settings = self::byName($result['settings']);

        $this->assertSame([60.0, 'RESOLVED'], [$settings['request_terminate_timeout']['seconds'], $settings['request_terminate_timeout']['status']]);
        $this->assertSame(85.0, $settings['fastcgi_read_timeout']['seconds']);
        $this->assertSame([65.0, '`nginx -T`, the configuration as loaded'], [$settings['keepalive_timeout']['seconds'], $settings['keepalive_timeout']['source']]);
        $this->assertSame(5.0, $settings['lock_timeout']['seconds']);
        $this->assertSame(30.0, $settings['transaction_timeout']['seconds']);

        // Only the entry point of the router with TLS; the defaults of Traefik 3.
        $this->assertArrayHasKey('entry point https: respondingTimeouts.readTimeout', $settings);
        $this->assertArrayNotHasKey('entry point http: respondingTimeouts.readTimeout', $settings);
        $this->assertSame([60.0, 'set by no source: Traefik\'s documented default of the proxy\'s version'], [$settings['entry point https: respondingTimeouts.readTimeout']['seconds'], $settings['entry point https: respondingTimeouts.readTimeout']['source']]);
        $this->assertSame(0.0, $settings['entry point https: respondingTimeouts.writeTimeout']['seconds']);
        $this->assertSame(0.0, $settings['servers transport default: forwardingTimeouts.responseHeaderTimeout']['seconds']);
        $this->assertSame(['DOCUMENTED', 125.0], [$settings['the origin\'s response timeout']['status'], $settings['the origin\'s response timeout']['seconds']]);

        $this->assertSame([0, 0], [$result['missing'], $result['failed']]);
        $this->assertSame([true, true, true, true, true], array_column($result['relations'], 'holds'));

        $table = TimeoutResolver::markdown($result);
        $this->assertStringContainsString("P3_MISSING 0\nP3_RELATIONS_FAILED 0\n", $table);
        $this->assertStringNotContainsString('redacted', $table);
    }

    public function test_the_api_argument_environment_labels_and_ingress_each_set_a_value_with_their_source(): void
    {
        $api = '[{"name": "https", "address": ":443", "transport": {"respondingTimeouts": {"readTimeout": "1m30s", "idleTimeout": "3m0s"}}}]';
        $ingress = '{"http": {"routers": {"main": {"entryPoints": ["https"], "tls": {}}}, "serversTransports": {"bk": {"forwardingTimeouts": {"responseHeaderTimeout": "120s"}}}}}';
        $result = TimeoutResolver::resolve(self::input([
            'proxy-version' => 'Version: v3.1.0',
            'proxy-api' => $api,
            'proxy-env' => "TRAEFIK_SERVERSTRANSPORT_FORWARDINGTIMEOUTS_DIALTIMEOUT=10s\n",
            'labels' => "traefik.http.services.app.loadbalancer.serverstransport=bk@file\n",
            'ingress:common.yaml' => $ingress,
        ]));
        $settings = self::byName($result['settings']);

        $this->assertSame([90.0, 'the proxy\'s own API on its loopback (the effective value)'], [$settings['entry point https: respondingTimeouts.readTimeout']['seconds'], $settings['entry point https: respondingTimeouts.readTimeout']['source']]);
        $this->assertSame(0.0, $settings['entry point https: respondingTimeouts.writeTimeout']['seconds']);
        $this->assertSame([120.0, 'BantuKasir\'s ingress file'], [$settings['servers transport bk: forwardingTimeouts.responseHeaderTimeout']['seconds'], $settings['servers transport bk: forwardingTimeouts.responseHeaderTimeout']['source']]);
        $this->assertSame(30.0, $settings['servers transport bk: forwardingTimeouts.dialTimeout']['seconds']);
        $this->assertSame(120.0, $settings['common.yaml.http.serversTransports.bk.forwardingTimeouts.responseHeaderTimeout']['seconds']);
        $this->assertSame(0, $result['missing']);
    }

    public function test_disagreeing_sources_an_unknown_version_an_unparsed_file_and_an_unread_ingress_are_missing_never_guessed(): void
    {
        $disagree = self::byName(TimeoutResolver::resolve(self::input([
            'proxy-version' => 'Version: 3.2.0',
            'proxy-args' => "--entrypoints.https.transport.respondingtimeouts.readtimeout=60s\n",
            'proxy-env' => "TRAEFIK_ENTRYPOINTS_HTTPS_TRANSPORT_RESPONDINGTIMEOUTS_READTIMEOUT=30s\n",
            'proxy-static' => "      idleTimeout: 10s\n",
            'ingress:a.yaml' => self::INGRESS,
        ]))['settings']);
        $this->assertSame('MISSING', $disagree['entry point https: respondingTimeouts.readTimeout']['status']);
        $this->assertStringContainsString('disagree', $disagree['entry point https: respondingTimeouts.readTimeout']['source']);
        $this->assertSame('MISSING', $disagree['entry point https: respondingTimeouts.idleTimeout']['status']);
        $this->assertStringContainsString('cannot parse', $disagree['entry point https: respondingTimeouts.idleTimeout']['source']);

        $unknown = TimeoutResolver::resolve(self::input(['proxy-version' => 'Version: 2.10.7', 'ingress:a.yaml' => self::INGRESS]));
        $this->assertSame('MISSING', self::byName($unknown['settings'])['entry point https: respondingTimeouts.writeTimeout']['status']);
        $this->assertGreaterThan(0, $unknown['missing']);
        $this->assertContains(null, array_column($unknown['relations'], 'holds'));

        $unread = TimeoutResolver::resolve(self::input(['proxy-version' => 'Version: 3.2.0', 'ingress:a.yaml' => '{"http": {"routers": ']));
        $this->assertSame('MISSING', self::byName($unread['settings'])['the entry point of BantuKasir\'s HTTPS routers']['status']);

        // A servers transport whose value is no duration is MISSING, never the version's default.
        $unparsed = self::byName(TimeoutResolver::resolve(self::input([
            'proxy-version' => 'Version: 3.2.0',
            'labels' => "traefik.http.services.app.loadbalancer.serverstransport=bk@file\n",
            'ingress:a.yaml' => '{"http": {"routers": {"main": {"entryPoints": ["https"], "tls": {}}}, "serversTransports": {"bk": {"forwardingTimeouts": {"dialTimeout": "soon"}}}}}',
        ]))['settings']);
        $this->assertSame('MISSING', $unparsed['servers transport bk: forwardingTimeouts.dialTimeout']['status']);
        $this->assertSame('RESOLVED', $unparsed['servers transport bk: forwardingTimeouts.idleConnTimeout']['status']);

        $noProxy = TimeoutResolver::resolve(self::input([]));
        $this->assertSame('MISSING', self::byName($noProxy['settings'])['every setting']['status']);
        $this->assertStringContainsString('P3_MISSING ', TimeoutResolver::markdown($noProxy));

        $noImage = TimeoutResolver::resolve("@@@PERF-SECTION proxy-version@@@\nVersion: 3.2.0\n");
        $this->assertSame('MISSING', self::byName($noImage['settings'])['request_terminate_timeout']['status']);
        $this->assertSame('MISSING', self::byName($noImage['settings'])['fastcgi_read_timeout']['status']);
        $this->assertSame('MISSING', self::byName($noImage['settings'])['lock_timeout']['status']);
    }

    public function test_a_timeout_below_the_application_or_a_role_limit_unlike_env_31_fails_its_relation(): void
    {
        $result = TimeoutResolver::resolve(self::input([
            'proxy-version' => 'Version: 3.3.4',
            'proxy-args' => "--entrypoints.https.transport.respondingtimeouts.readtimeout=30s\n",
            'ingress:a.yaml' => self::INGRESS,
        ], "lock_timeout=5s\nstatement_timeout=0\nidle_in_transaction_session_timeout=30s\ntransaction_timeout=30s\n"));

        $this->assertSame([false, true, true, true, false], array_column($result['relations'], 'holds'));
        $this->assertSame(2, $result['failed']);
        $this->assertStringContainsString('below 60 s: The shared proxy entry point https: respondingTimeouts.readTimeout', TimeoutResolver::markdown($result));
    }

    public function test_durations_of_go_nginx_and_postgresql_are_read_and_anything_else_is_none(): void
    {
        foreach (['60s' => 60.0, '1m0s' => 60.0, '1m30s' => 90.0, '3m0s' => 180.0, '500ms' => 0.5, '0s' => 0.0, '0' => 0.0, '85' => 85.0, '1h' => 3600.0, '30min' => 1800.0, '"90s"' => 90.0] as $text => $seconds) {
            $this->assertSame($seconds, TimeoutResolver::seconds((string) $text), (string) $text);
        }

        $this->assertSame(5.0, TimeoutResolver::seconds('5000', true));

        foreach (['', 'off', '60 s', '1m0', 'sixty', '60sx'] as $text) {
            $this->assertNull(TimeoutResolver::seconds($text), $text);
        }
    }

    /**
     * The image's and the database's sections as the target gives them, and the proxy's sections.
     *
     * @param  array<string, string>  $proxy
     */
    private static function input(array $proxy, string $database = self::DB): string
    {
        $sections = ['fpm' => self::FPM, 'nginx' => self::NGINX, 'db' => $database, ...$proxy];
        $text = '';

        foreach ($sections as $name => $content) {
            $text .= '@@@PERF-SECTION '.$name."@@@\n".$content."\n";
        }

        return $text;
    }

    /**
     * @param  list<array{layer: string, name: string, seconds: float|null, status: string, source: string}>  $settings
     * @return array<string, array{layer: string, name: string, seconds: float|null, status: string, source: string}>
     */
    private static function byName(array $settings): array
    {
        $named = [];

        foreach ($settings as $setting) {
            $named[$setting['name']] = $setting;
        }

        return $named;
    }
}
