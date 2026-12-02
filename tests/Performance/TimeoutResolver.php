<?php

namespace Tests\Performance;

use JsonException;

/**
 * Step P-3 of TASK-048 (TECHNICAL_RULES section 9 and TR-TIME-03; ENVIRONMENTS section 7; D-161 Q-5): the
 * effective value of every timeout on a request's path, each with its source, from what the operator runner
 * read on the server by read-only commands (tests/Performance/operator/perf01-runner.sh) and gave on the
 * standard input of `perf.php timeouts`, in sections that start with a line `@@@PERF-SECTION <name>@@@`:
 *
 *   fpm            `php-fpm -tt` in the target's application container: the pools as loaded
 *   nginx          `nginx -T` in the same container: the configuration as loaded
 *   db             `name=value` lines, the runtime role's settings of pg_db_role_setting on the target
 *   proxy-version  `Version: ` and the shared proxy image's label org.opencontainers.image.version
 *   proxy-api      the JSON of the proxy's own API `GET /api/entrypoints` on its loopback, when it answers
 *   proxy-args     the proxy's arguments whose keys name a timeout or a servers transport
 *   proxy-env      the proxy's TRAEFIK_ variables whose names name a timeout or a servers transport
 *   proxy-static   the proxy's argument that names a static file, or lines of one that name a timeout: the
 *                  runner does not read the file and the image holds no YAML or TOML parser, so what it may
 *                  set is MISSING, never guessed
 *   labels         the staging application container's labels that name a servers transport or a timeout
 *   ingress:<file> BantuKasir's ingress file as JSON, its hostnames and credential removed by the runner
 *
 * A value is RESOLVED with its source, DOCUMENTED (Cloudflare's fixed origin timeout of the Free plan and the
 * client's wait, which no command on the server can read), or MISSING: when no source can be read, when two
 * sources disagree and the proxy's API does not answer, when a file that sets it cannot be parsed, or when the
 * proxy's version has no default in DEFAULTS. Then the relations of TECHNICAL_RULES section 9 are checked.
 * It prints only the settings' names, values and sources: no host, address or credential.
 *
 * @phpstan-type Setting array{layer: string, name: string, seconds: float|null, status: string, source: string}
 * @phpstan-type Relation array{rule: string, holds: bool|null, detail: string}
 */
final class TimeoutResolver
{
    public const string RESOLVED = 'RESOLVED';

    public const string DOCUMENTED = 'DOCUMENTED';

    public const string MISSING = 'MISSING';

    /** Cloudflare's wait for the origin, fixed on the Free plan (ENVIRONMENTS section 7). */
    public const int CLOUDFLARE_SECONDS = 125;

    /** The client's wait before UNCERTAIN (ENVIRONMENTS section 7; TECHNICAL_RULES section 9). */
    public const int CLIENT_SECONDS = 65;

    /** The application's limit per request (TECHNICAL_RULES section 9). */
    public const int APPLICATION_SECONDS = 60;

    /** The hard end of TR-TIME-03 and the record-check wait of RF-6. */
    public const int HARD_END_SECONDS = 90;

    public const int RECORD_CHECK_SECONDS = 600;

    /**
     * Traefik's documented defaults by major version (Traefik v3 documentation: EntryPoints,
     * transport.respondingTimeouts; ServersTransport, forwardingTimeouts), in seconds, 0 meaning none.
     */
    public const array DEFAULTS = [
        3 => [
            'readTimeout' => 60.0,
            'writeTimeout' => 0.0,
            'idleTimeout' => 180.0,
            'dialTimeout' => 30.0,
            'responseHeaderTimeout' => 0.0,
            'idleConnTimeout' => 90.0,
        ],
    ];

    /** nginx's documented defaults of the directives that P-3 reads. */
    private const array NGINX_DEFAULTS = [
        'fastcgi_read_timeout' => 60.0,
        'fastcgi_send_timeout' => 60.0,
        'client_header_timeout' => 60.0,
        'client_body_timeout' => 60.0,
        'send_timeout' => 60.0,
        'keepalive_timeout' => 75.0,
    ];

    /** The runtime role's limits of ENVIRONMENTS ENV-31, in seconds, as database/setup/setup.sql sets them. */
    private const array ROLE_LIMITS = [
        'lock_timeout' => 5.0,
        'statement_timeout' => 10.0,
        'idle_in_transaction_session_timeout' => 30.0,
        'transaction_timeout' => 30.0,
    ];

    private const array RESPONDING = ['readTimeout', 'writeTimeout', 'idleTimeout'];

    private const array FORWARDING = ['dialTimeout', 'responseHeaderTimeout', 'idleConnTimeout'];

    /**
     * @return array{settings: list<Setting>, relations: list<Relation>, missing: int, failed: int}
     */
    public static function resolve(string $input): array
    {
        $sections = self::sections($input);
        $settings = [
            ...self::fpm($sections['fpm'] ?? null),
            ...self::nginx($sections['nginx'] ?? null),
            ...self::database($sections['db'] ?? null),
            ...self::proxy($sections),
            ['layer' => 'Cloudflare', 'name' => 'the origin\'s response timeout', 'seconds' => (float) self::CLOUDFLARE_SECONDS, 'status' => self::DOCUMENTED, 'source' => 'fixed on the Free plan (ENVIRONMENTS section 7); no step on the server can read it'],
            ['layer' => 'The client', 'name' => 'the wait before UNCERTAIN', 'seconds' => (float) self::CLIENT_SECONDS, 'status' => self::DOCUMENTED, 'source' => 'the repository (ENVIRONMENTS section 7; TECHNICAL_RULES section 9)'],
        ];
        $relations = self::relations($settings);

        return [
            'settings' => $settings,
            'relations' => $relations,
            'missing' => count(array_filter($settings, static fn (array $setting): bool => $setting['status'] === self::MISSING)),
            'failed' => count(array_filter($relations, static fn (array $relation): bool => $relation['holds'] === false)),
        ];
    }

    /**
     * @param  array{settings: list<Setting>, relations: list<Relation>, missing: int, failed: int}  $result
     */
    public static function markdown(array $result): string
    {
        $lines = ['| Layer | Setting | Effective value | Status | Source |', '| --- | --- | --- | --- | --- |'];

        foreach ($result['settings'] as $setting) {
            $lines[] = sprintf('| %s | %s | %s | %s | %s |', $setting['layer'], $setting['name'], self::shown($setting['seconds'], $setting['status']), $setting['status'], $setting['source']);
        }

        $lines[] = '';
        $lines[] = '| Relation (TECHNICAL_RULES section 9; TR-TIME-03) | Result | Detail |';
        $lines[] = '| --- | --- | --- |';

        foreach ($result['relations'] as $relation) {
            $lines[] = sprintf('| %s | %s | %s |', $relation['rule'], match ($relation['holds']) {
                true => 'HOLDS',
                false => 'FAILS',
                null => 'MISSING',
            }, $relation['detail']);
        }

        $lines[] = '';
        $lines[] = sprintf('P3_MISSING %d', $result['missing'] + count(array_filter($result['relations'], static fn (array $relation): bool => $relation['holds'] === null)));
        $lines[] = sprintf('P3_RELATIONS_FAILED %d', $result['failed']);

        return implode("\n", $lines)."\n";
    }

    /**
     * Seconds from a duration of Go (1m0s, 90s, 500ms, 0s), of nginx (85s, 1m, 65) or of PostgreSQL (5s, 10000,
     * 30min, 0); null when the text is no duration. A bare number is seconds, except for PostgreSQL, whose
     * bare number is milliseconds ($bareMilliseconds).
     */
    public static function seconds(string $text, bool $bareMilliseconds = false): ?float
    {
        $text = strtolower(trim($text, " \t\"'"));

        if (preg_match('/^[0-9]+(\.[0-9]+)?$/D', $text) === 1) {
            return $bareMilliseconds ? (float) $text / 1000 : (float) $text;
        }

        if (preg_match_all('/([0-9]+(?:\.[0-9]+)?)(ms|us|µs|ns|min|h|m|s|d)/', $text, $parts, PREG_SET_ORDER) === 0 || implode('', array_column($parts, 0)) !== $text) {
            return null;
        }

        $total = 0.0;

        foreach ($parts as [, $number, $unit]) {
            $total += (float) $number * match ($unit) {
                'd' => 86400.0,
                'h' => 3600.0,
                'm', 'min' => 60.0,
                's' => 1.0,
                'ms' => 0.001,
                default => 0.000001,
            };
        }

        return $total;
    }

    /**
     * @return array<string, string>
     */
    private static function sections(string $input): array
    {
        $sections = [];
        $name = null;

        foreach (preg_split('/\R/', $input) ?: [] as $line) {
            if (preg_match('/^@@@PERF-SECTION ([a-z][a-z0-9.:_-]*)@@@$/D', $line, $match) === 1) {
                $name = $match[1];
                $sections[$name] = '';

                continue;
            }

            if ($name !== null) {
                $sections[$name] .= $line."\n";
            }
        }

        return $sections;
    }

    /**
     * PHP-FPM's request_terminate_timeout of the pool www, the application's (docker/app/php-fpm.conf).
     *
     * @return list<Setting>
     */
    private static function fpm(?string $dump): array
    {
        $layer = 'The image: PHP-FPM, pool www';
        $pool = null;
        $value = null;

        foreach (preg_split('/\R/', $dump ?? '') ?: [] as $line) {
            if (preg_match('/\[([A-Za-z0-9_-]+)\]\s*$/', $line, $match) === 1) {
                $pool = $match[1];

                continue;
            }

            if ($pool === 'www' && preg_match('/\brequest_terminate_timeout\s*=\s*(\S+)/', $line, $match) === 1) {
                $value = self::seconds($match[1]);
            }
        }

        return [$value === null
            ? self::missing($layer, 'request_terminate_timeout', '`php-fpm -tt` gave no value for the pool www')
            : self::resolved($layer, 'request_terminate_timeout', $value, '`php-fpm -tt`, the pools as loaded')];
    }

    /**
     * The directives of nginx as loaded; where one is set more than once, the smallest value, which ends a
     * request first; where none is set, nginx's documented default.
     *
     * @return list<Setting>
     */
    private static function nginx(?string $dump): array
    {
        $layer = 'The image: nginx';

        if ($dump === null || ! str_contains($dump, 'configuration file')) {
            return array_map(static fn (string $name): array => self::missing($layer, $name, '`nginx -T` could not be read'), array_keys(self::NGINX_DEFAULTS));
        }

        $settings = [];

        $configuration = (string) preg_replace('/#.*$/m', '', $dump);

        foreach (self::NGINX_DEFAULTS as $name => $default) {
            preg_match_all('/^\s*'.$name.'\s+([^;\s]+)[^;]*;/m', $configuration, $values);
            $seconds = [];
            $unreadable = false;

            foreach ($values[1] as $value) {
                $parsed = self::seconds($value);
                $unreadable = $unreadable || $parsed === null;

                if ($parsed !== null) {
                    $seconds[] = $parsed;
                }
            }

            if ($unreadable) {
                $settings[] = self::missing($layer, $name, '`nginx -T` holds a value that is no duration');
            } elseif ($seconds === []) {
                $settings[] = self::resolved($layer, $name, $default, 'not set: nginx\'s documented default');
            } else {
                $settings[] = self::resolved($layer, $name, min($seconds), '`nginx -T`, the configuration as loaded'.(count(array_unique($seconds)) > 1 ? ' (the smallest of its values)' : ''));
            }
        }

        return $settings;
    }

    /**
     * The runtime role's limits in the target's database, made by ENV-30's script as staging's were.
     *
     * @return list<Setting>
     */
    private static function database(?string $settings): array
    {
        $layer = 'PostgreSQL: the runtime role';

        if ($settings === null || trim($settings) === '') {
            return array_map(static fn (string $name): array => self::missing($layer, $name, 'pg_db_role_setting could not be read'), array_keys(self::ROLE_LIMITS));
        }

        // Each limit's text as the role sets it, or null when the role does not set it.
        $values = array_fill_keys(array_keys(self::ROLE_LIMITS), null);

        foreach (preg_split('/\R/', $settings) ?: [] as $line) {
            if (preg_match('/^([a-z_]+)=(.*)$/D', trim($line), $match) === 1 && array_key_exists($match[1], $values)) {
                $values[$match[1]] = $match[2];
            }
        }

        $result = [];

        foreach ($values as $name => $text) {
            $seconds = $text === null ? 0.0 : self::seconds($text, true);
            $result[] = $seconds === null
                ? self::missing($layer, $name, 'pg_db_role_setting holds a value that is no duration')
                : self::resolved($layer, $name, $seconds, $text === null ? 'not set for the role: PostgreSQL\'s default, none' : 'pg_db_role_setting of the target, made by ENV-30\'s script');
        }

        return $result;
    }

    /**
     * The shared proxy's entry point of BantuKasir's HTTPS routers and the servers transport of their
     * service, and any timeout that BantuKasir's ingress files set.
     *
     * @param  array<string, string>  $sections
     * @return list<Setting>
     */
    private static function proxy(array $sections): array
    {
        $layer = 'The shared proxy';

        if (! isset($sections['proxy-version'])) {
            return [self::missing($layer, 'every setting', 'the runner read nothing of the proxy (its container was not found)')];
        }

        $major = preg_match('/\bv?([0-9]+)\.[0-9]+\.[0-9]+\b/', $sections['proxy-version'], $match) === 1 ? (int) $match[1] : null;
        $defaults = $major === null ? null : (self::DEFAULTS[$major] ?? null);
        $settings = [[
            'layer' => $layer,
            'name' => 'version',
            'seconds' => null,
            'status' => $major === null ? self::MISSING : self::RESOLVED,
            'source' => $major === null ? 'the proxy image\'s version label gave no version' : 'major version '.$major.($defaults === null ? ', for which the resolver holds no documented default' : '').', from the proxy image\'s version label',
        ]];

        $ingress = self::ingress($sections);
        $entryPoints = $ingress['entryPoints'];
        // A static file named by the arguments, which the runner does not read, may set any of them.
        $staticLines = strtolower($sections['proxy-static'] ?? '');
        $staticLines = str_contains($staticLines, 'configfile') ? $staticLines.' respondingtimeouts forwardingtimeouts' : $staticLines;
        $api = self::api($sections['proxy-api'] ?? '');

        if ($ingress['readable'] === false) {
            $settings[] = self::missing($layer, 'the entry point of BantuKasir\'s HTTPS routers', 'BantuKasir\'s ingress files could not be read or parsed');
        }

        foreach ($entryPoints as $entryPoint) {
            foreach (self::RESPONDING as $key) {
                $name = sprintf('entry point %s: respondingTimeouts.%s', $entryPoint, $key);
                $fromApi = $api[$entryPoint][$key] ?? null;

                if ($fromApi !== null) {
                    $settings[] = self::resolved($layer, $name, $fromApi, 'the proxy\'s own API on its loopback (the effective value)');

                    continue;
                }

                $settings[] = self::fromStatic(
                    $layer,
                    $name,
                    self::argument($sections['proxy-args'] ?? '', sprintf('entrypoints.%s.transport.respondingtimeouts.%s', strtolower($entryPoint), strtolower($key))),
                    self::environment($sections['proxy-env'] ?? '', sprintf('TRAEFIK_ENTRYPOINTS_%s_TRANSPORT_RESPONDINGTIMEOUTS_%s', strtoupper($entryPoint), strtoupper($key))),
                    str_contains($staticLines, strtolower($key)) || str_contains($staticLines, 'respondingtimeouts'),
                    $defaults[$key] ?? null,
                );
            }
        }

        $transport = self::transportName($sections['labels'] ?? '');

        foreach (self::FORWARDING as $key) {
            $name = sprintf('servers transport %s: forwardingTimeouts.%s', $transport ?? 'default', $key);

            if ($transport !== null) {
                $value = $ingress['transports'][$transport][$key] ?? null;
                $settings[] = match (true) {
                    $value !== null => self::resolved($layer, $name, $value, 'BantuKasir\'s ingress file'),
                    array_key_exists($key, $ingress['transports'][$transport] ?? []) => self::missing($layer, $name, 'BantuKasir\'s ingress file holds a value that is no duration'),
                    isset($ingress['transports'][$transport]) && $defaults !== null => self::resolved($layer, $name, $defaults[$key], 'not set in its definition: Traefik\'s documented default'),
                    default => self::missing($layer, $name, 'the application\'s labels name a servers transport whose definition the runner could not read'),
                };

                continue;
            }

            $settings[] = self::fromStatic(
                $layer,
                $name,
                self::argument($sections['proxy-args'] ?? '', 'serverstransport.forwardingtimeouts.'.strtolower($key)),
                self::environment($sections['proxy-env'] ?? '', 'TRAEFIK_SERVERSTRANSPORT_FORWARDINGTIMEOUTS_'.strtoupper($key)),
                str_contains($staticLines, strtolower($key)) || str_contains($staticLines, 'forwardingtimeouts'),
                $defaults[$key] ?? null,
            );
        }

        foreach ($ingress['timeouts'] as $path => $value) {
            $settings[] = $value === null
                ? self::missing('BantuKasir\'s ingress', $path, 'a value that is no duration')
                : self::resolved('BantuKasir\'s ingress', $path, $value, 'BantuKasir\'s ingress file');
        }

        return $settings;
    }

    /**
     * A setting of the proxy's static configuration: its argument and its environment variable when they
     * agree, either alone, a static file that sets it MISSING, otherwise the version's documented default.
     *
     * @return Setting
     */
    private static function fromStatic(string $layer, string $name, ?float $argument, ?float $environment, bool $inStaticFile, ?float $default): array
    {
        return match (true) {
            $argument !== null && $environment !== null && $argument !== $environment => self::missing($layer, $name, 'the argument and the environment variable disagree, and the API did not answer'),
            $argument !== null => self::resolved($layer, $name, $argument, 'the proxy\'s argument'),
            $environment !== null => self::resolved($layer, $name, $environment, 'the proxy\'s environment variable'),
            $inStaticFile => self::missing($layer, $name, 'the proxy\'s static file sets a timeout that the resolver cannot parse'),
            $default !== null => self::resolved($layer, $name, $default, 'set by no source: Traefik\'s documented default of the proxy\'s version'),
            default => self::missing($layer, $name, 'set by no source, and no documented default of the proxy\'s version'),
        };
    }

    private static function argument(string $arguments, string $key): ?float
    {
        foreach (preg_split('/\R/', $arguments) ?: [] as $line) {
            if (preg_match('/^--?([^=\s]+)=(\S+)$/D', trim($line), $match) === 1 && strtolower($match[1]) === $key) {
                return self::seconds($match[2]);
            }
        }

        return null;
    }

    private static function environment(string $variables, string $name): ?float
    {
        foreach (preg_split('/\R/', $variables) ?: [] as $line) {
            if (preg_match('/^([A-Z0-9_]+)=(\S+)$/D', trim($line), $match) === 1 && $match[1] === $name) {
                return self::seconds($match[2]);
            }
        }

        return null;
    }

    /**
     * The servers transport that the application's labels name for its service, or null for the default.
     */
    private static function transportName(string $labels): ?string
    {
        foreach (preg_split('/\R/', $labels) ?: [] as $line) {
            if (preg_match('/^traefik\.http\.services\.[^.=]+\.loadbalancer\.serverstransport=([^@\s]+)(@\S+)?$/Di', trim($line), $match) === 1) {
                return $match[1];
            }
        }

        return null;
    }

    /**
     * The entry points' responding timeouts as the proxy's API reports them.
     *
     * @return array<string, array<string, float>>
     */
    private static function api(string $json): array
    {
        try {
            $data = json_decode(trim($json), true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        $found = [];

        foreach (is_array($data) ? $data : [] as $entryPoint) {
            $name = is_array($entryPoint) && is_string($entryPoint['name'] ?? null) ? $entryPoint['name'] : null;
            $transport = is_array($entryPoint) && is_array($entryPoint['transport'] ?? null) ? $entryPoint['transport'] : [];
            $timeouts = is_array($transport['respondingTimeouts'] ?? null) ? $transport['respondingTimeouts'] : null;

            if ($name === null || $timeouts === null) {
                continue;
            }

            foreach (self::RESPONDING as $key) {
                $value = $timeouts[$key] ?? '0s';
                $seconds = is_string($value) || is_int($value) ? self::seconds((string) $value) : null;

                if ($seconds !== null) {
                    $found[$name][$key] = $seconds;
                }
            }
        }

        return $found;
    }

    /**
     * What BantuKasir's ingress files give: the entry points of its routers with TLS, the servers
     * transports they define, and every key that names a timeout, by its path.
     *
     * @param  array<string, string>  $sections
     * @return array{readable: bool, entryPoints: list<string>, transports: array<string, array<string, float|null>>, timeouts: array<string, float|null>}
     */
    private static function ingress(array $sections): array
    {
        $entryPoints = [];
        $transports = [];
        $timeouts = [];
        $files = 0;

        foreach ($sections as $name => $content) {
            if (! str_starts_with($name, 'ingress:')) {
                continue;
            }

            try {
                $data = json_decode($content, true, 64, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                return ['readable' => false, 'entryPoints' => [], 'transports' => [], 'timeouts' => []];
            }

            if (! is_array($data)) {
                return ['readable' => false, 'entryPoints' => [], 'transports' => [], 'timeouts' => []];
            }

            $files++;
            $http = is_array($data['http'] ?? null) ? $data['http'] : [];

            foreach (is_array($http['routers'] ?? null) ? $http['routers'] : [] as $router) {
                if (is_array($router) && isset($router['tls']) && is_array($router['entryPoints'] ?? null)) {
                    foreach ($router['entryPoints'] as $entryPoint) {
                        if (is_string($entryPoint) && preg_match('/^[A-Za-z0-9_-]+$/D', $entryPoint) === 1 && ! in_array($entryPoint, $entryPoints, true)) {
                            $entryPoints[] = $entryPoint;
                        }
                    }
                }
            }

            foreach (is_array($http['serversTransports'] ?? null) ? $http['serversTransports'] : [] as $transport => $definition) {
                $forwarding = is_array($definition) && is_array($definition['forwardingTimeouts'] ?? null) ? $definition['forwardingTimeouts'] : [];
                $transports[(string) $transport] = [];

                foreach (self::FORWARDING as $key) {
                    $value = $forwarding[$key] ?? null;

                    if ($value !== null) {
                        $transports[(string) $transport][$key] = is_string($value) || is_int($value) ? self::seconds((string) $value) : null;
                    }
                }
            }

            self::timeoutKeys($data, substr($name, 8), $timeouts);
        }

        return ['readable' => $files > 0, 'entryPoints' => $entryPoints, 'transports' => $transports, 'timeouts' => $timeouts];
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @param  array<string, float|null>  $timeouts
     */
    private static function timeoutKeys(array $data, string $path, array &$timeouts): void
    {
        foreach ($data as $key => $value) {
            $here = $path.'.'.$key;

            if (is_array($value)) {
                self::timeoutKeys($value, $here, $timeouts);
            } elseif (stripos((string) $key, 'timeout') !== false) {
                $timeouts[$here] = is_string($value) || is_int($value) ? self::seconds((string) $value) : null;
            }
        }
    }

    /**
     * @param  list<Setting>  $settings
     * @return list<Relation>
     */
    private static function relations(array $settings): array
    {
        $value = static function (string $layer, string $name) use ($settings): ?float {
            foreach ($settings as $setting) {
                if (str_starts_with($setting['layer'], $layer) && $setting['name'] === $name && $setting['status'] !== self::MISSING) {
                    return $setting['seconds'];
                }
            }

            return null;
        };
        $missing = count(array_filter($settings, static fn (array $setting): bool => $setting['status'] === self::MISSING)) > 0;

        // The timeouts that bound a request on its way (an idle connection's are not among them).
        $path = [];

        foreach ($settings as $setting) {
            $bounding = ($setting['layer'] === 'The image: nginx' && in_array($setting['name'], ['fastcgi_read_timeout', 'fastcgi_send_timeout', 'client_body_timeout', 'client_header_timeout', 'send_timeout'], true))
                || ($setting['layer'] === 'The shared proxy' && preg_match('/(readTimeout|writeTimeout|responseHeaderTimeout)$/', $setting['name']) === 1)
                || ($setting['layer'] === 'BantuKasir\'s ingress' && preg_match('/(read|write|responseheader)timeout$/i', $setting['name']) === 1);

            if ($bounding && $setting['status'] !== self::MISSING && $setting['seconds'] !== null) {
                $path[$setting['layer'].' '.$setting['name']] = $setting['seconds'];
            }
        }

        $application = $value('The image: PHP-FPM', 'request_terminate_timeout');
        $fastcgi = $value('The image: nginx', 'fastcgi_read_timeout');
        $short = array_filter($path, static fn (float $seconds): bool => $seconds > 0 && $seconds < self::APPLICATION_SECONDS);
        $finite = array_filter([...$path, 'Cloudflare' => (float) self::CLOUDFLARE_SECONDS], static fn (float $seconds): bool => $seconds > 0);
        $longest = $finite === [] ? 0.0 : max($finite);
        $unknownRoles = 0;
        $wrongRoles = 0;
        $roleDetails = [];

        foreach (self::ROLE_LIMITS as $name => $limit) {
            $actual = $value('PostgreSQL', $name);
            $unknownRoles += $actual === null ? 1 : 0;
            $wrongRoles += $actual !== null && abs($actual - $limit) > 0.0001 ? 1 : 0;
            $roleDetails[] = $name.' '.self::number($actual).' s';
        }

        return [
            [
                'rule' => 'Every proxy and web-server timeout of the path is at least 60 s, or none',
                'holds' => $short !== [] ? false : ($missing ? null : true),
                'detail' => $short === [] ? sprintf('%d timeouts read, the shortest finite %s', count($path), self::shortest($path)) : 'below 60 s: '.implode(', ', array_keys($short)),
            ],
            [
                'rule' => 'The application\'s limit is 60 s, and the client waits longer',
                'holds' => $application === null ? null : (abs($application - self::APPLICATION_SECONDS) < 0.0001 && $application < self::CLIENT_SECONDS),
                'detail' => $application === null ? 'request_terminate_timeout MISSING' : sprintf('application %s s, client %d s', self::number($application), self::CLIENT_SECONDS),
            ],
            [
                'rule' => 'nginx waits for PHP-FPM longer than its limit, so that the application decides',
                'holds' => $application === null || $fastcgi === null ? null : $fastcgi > $application,
                'detail' => sprintf('fastcgi_read_timeout %s s', self::number($fastcgi)),
            ],
            [
                'rule' => 'The longest finite timeout of the path plus the hard end of about 90 s is within the record-check wait of 10 minutes',
                // A MISSING timeout may be the longest: the relation then holds only as unknown, or fails.
                'holds' => $longest + self::HARD_END_SECONDS > self::RECORD_CHECK_SECONDS ? false : ($missing ? null : true),
                'detail' => sprintf('%s s + %d s against %d s', self::number($longest), self::HARD_END_SECONDS, self::RECORD_CHECK_SECONDS),
            ],
            [
                'rule' => 'The runtime role\'s limits are those of ENV-31 (lock 5 s, statement 10 s, idle in a transaction 30 s, transaction 30 s)',
                'holds' => $wrongRoles > 0 ? false : ($unknownRoles > 0 ? null : true),
                'detail' => implode(', ', $roleDetails),
            ],
        ];
    }

    /**
     * @param  array<string, float>  $path
     */
    private static function shortest(array $path): string
    {
        $finite = array_filter($path, static fn (float $seconds): bool => $seconds > 0);

        return $finite === [] ? 'none' : self::number(min($finite)).' s';
    }

    private static function number(?float $seconds): string
    {
        return $seconds === null ? '—' : rtrim(rtrim(sprintf('%.3f', $seconds), '0'), '.');
    }

    private static function shown(?float $seconds, string $status): string
    {
        return match (true) {
            $status === self::MISSING => '—',
            $seconds === null => '—',
            $seconds === 0.0 => 'none (0)',
            default => self::number($seconds).' s',
        };
    }

    /**
     * @return Setting
     */
    private static function resolved(string $layer, string $name, float $seconds, string $source): array
    {
        return ['layer' => $layer, 'name' => $name, 'seconds' => $seconds, 'status' => self::RESOLVED, 'source' => $source];
    }

    /**
     * @return Setting
     */
    private static function missing(string $layer, string $name, string $why): array
    {
        return ['layer' => $layer, 'name' => $name, 'seconds' => null, 'status' => self::MISSING, 'source' => $why];
    }
}
