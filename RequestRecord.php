<?php

namespace dokuwiki\plugin\logged;

/**
 * A single request, as it will appear in the log.
 *
 * Deliberately free of globals, superglobals and filesystem access: the caller
 * collects the request context, this class decides which parts of it get logged
 * and how they are encoded. That boundary is what makes the interesting logic
 * testable without booting DokuWiki.
 *
 * @license GPL 2 http://www.gnu.org/licenses/gpl-2.0.html
 */
final class RequestRecord
{
    /**
     * Switchable fields, as "config setting" => "key in the logged JSON".
     *
     * The context array uses the same keys as the JSON, so a setting also names
     * the context entry it reads.
     */
    private const OPTIONAL_FIELDS = [
        'user' => 'user',
        'host_name' => 'host',
        'query_string' => 'query',
        'user_agent' => 'ua',
    ];

    /** Regex delimiter for ns_exclude, matching config's SettingRegex */
    private const EXCLUDE_DELIMITER = '/';

    /** Regex flags for ns_exclude, matching config's SettingRegex */
    private const EXCLUDE_FLAGS = 'ui';

    /**
     * @param array $context Request data: id, act, ip, user, host, query, ua
     * @param array $options Plugin configuration: the toggles above plus ns_exclude
     */
    public function __construct(
        private readonly array $context,
        private readonly array $options
    ) {
    }

    /**
     * The client IP, for the log line's own IP column.
     *
     * Empty when IP logging is switched off.
     */
    public function ip(): string
    {
        return $this->enabled('ip') ? $this->value('ip') : '';
    }

    /**
     * The record as a compact JSON object, or null if this request is excluded.
     *
     * JSON escaping guarantees the result is free of tabs and newlines, so a
     * record can never break the one-line-per-request structure of the log,
     * whatever a client puts in its user agent or query string.
     */
    public function toJson(): ?string
    {
        if ($this->isExcluded()) return null;

        $json = json_encode(
            $this->fields(),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );

        return $json === false ? null : $json;
    }

    /**
     * The fields to log, in a stable order.
     */
    private function fields(): array
    {
        $fields = [
            'id' => $this->value('id'),
            'act' => $this->value('act'),
        ];

        foreach (self::OPTIONAL_FIELDS as $setting => $key) {
            if ($this->enabled($setting)) {
                $fields[$key] = $this->value($key);
            }
        }

        return $fields;
    }

    /**
     * Does this request's page match the exclusion pattern?
     *
     * ns_exclude is a single regular expression, applied unanchored to the page
     * id, so "playground" also covers "en:playground" and "jp:playground" as the
     * translation plugin creates them. Delimiter and flags match what the config
     * manager validates the setting with, so what passes there is what runs here.
     *
     * A pattern that does not compile cannot reach here through the config
     * manager, only through a hand-edited local.php. In that case we keep
     * logging: for an audit log, recording too much beats silently recording
     * nothing.
     */
    private function isExcluded(): bool
    {
        $pattern = $this->options['ns_exclude'] ?? '';
        if (!is_string($pattern) || $pattern === '') return false;

        $regex = self::EXCLUDE_DELIMITER . $pattern . self::EXCLUDE_DELIMITER . self::EXCLUDE_FLAGS;

        return @preg_match($regex, $this->value('id')) === 1;
    }

    /**
     * Read a context entry as a string.
     */
    private function value(string $key): string
    {
        $value = $this->context[$key] ?? '';

        return is_scalar($value) ? (string)$value : '';
    }

    /**
     * Is a field switched on?
     *
     * Settings that have been through the config manager come back as strings,
     * so this deliberately compares loosely rather than against the integer 1.
     */
    private function enabled(string $setting): bool
    {
        return (bool)($this->options[$setting] ?? false);
    }
}
