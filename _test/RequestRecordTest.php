<?php

namespace dokuwiki\plugin\logged\test;

use dokuwiki\plugin\logged\RequestRecord;
use DokuWikiTest;

/**
 * Tests for the record built for each logged request.
 *
 * @group plugin_logged
 * @group plugins
 */
class RequestRecordTest extends DokuWikiTest
{
    protected array $context = [
        'id' => 'wiki:syntax',
        'act' => 'show',
        'ip' => '192.0.2.10',
        'user' => 'bob',
        'host' => 'client.example.org',
        'query' => 'id=wiki:syntax&do=show',
        'ua' => 'Mozilla/5.0',
    ];

    protected array $options = [
        'ip' => 1,
        'user' => 1,
        'host_name' => 1,
        'query_string' => 1,
        'user_agent' => 1,
        'ns_exclude' => '',
    ];

    protected function record(array $context = [], array $options = []): RequestRecord
    {
        return new RequestRecord($context + $this->context, $options + $this->options);
    }

    protected function decode(RequestRecord $record): array
    {
        $json = $record->toJson();
        $this->assertNotNull($json);

        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    public function testLogsEveryEnabledField()
    {
        $this->assertSame(
            [
                'id' => 'wiki:syntax',
                'act' => 'show',
                'user' => 'bob',
                'host' => 'client.example.org',
                'query' => 'id=wiki:syntax&do=show',
                'ua' => 'Mozilla/5.0',
            ],
            $this->decode($this->record())
        );
    }

    public function testIdAndActionAreAlwaysLogged()
    {
        $fields = $this->decode($this->record([], [
            'user' => 0,
            'host_name' => 0,
            'query_string' => 0,
            'user_agent' => 0,
        ]));

        $this->assertSame(['id' => 'wiki:syntax', 'act' => 'show'], $fields);
    }

    /**
     * @dataProvider provideOptionalFields
     */
    public function testDisabledFieldIsOmitted($setting, $key)
    {
        $this->assertArrayHasKey($key, $this->decode($this->record()));
        $this->assertArrayNotHasKey($key, $this->decode($this->record([], [$setting => 0])));
    }

    public static function provideOptionalFields()
    {
        return [
            'user' => ['user', 'user'],
            'host name' => ['host_name', 'host'],
            'query string' => ['query_string', 'query'],
            'user agent' => ['user_agent', 'ua'],
        ];
    }

    public function testEnabledFieldIsLoggedEmptyWhenAbsent()
    {
        $fields = $this->decode($this->record(['user' => '']));

        $this->assertArrayHasKey('user', $fields);
        $this->assertSame('', $fields['user']);
    }

    /**
     * Settings that have been through the config manager arrive as strings.
     */
    public function testStringConfigValuesAreHonoured()
    {
        $this->assertArrayHasKey('user', $this->decode($this->record([], ['user' => '1'])));
        $this->assertArrayNotHasKey('user', $this->decode($this->record([], ['user' => '0'])));
    }

    public function testIpIsReportedSeparatelyFromTheJson()
    {
        $record = $this->record();

        $this->assertSame('192.0.2.10', $record->ip());
        $this->assertArrayNotHasKey('ip', $this->decode($record));
    }

    public function testIpIsEmptyWhenDisabled()
    {
        $this->assertSame('', $this->record([], ['ip' => 0])->ip());
    }

    /**
     * @dataProvider provideExclusions
     */
    public function testExclusionPattern($nsExclude, $id, $excluded)
    {
        $record = $this->record(['id' => $id], ['ns_exclude' => $nsExclude]);

        $this->assertSame($excluded, $record->toJson() === null);
    }

    public static function provideExclusions()
    {
        return [
            'no pattern logs everything' => ['', 'wiki:syntax', false],
            'a namespace' => ['wiki', 'wiki:syntax', true],
            'a deeper page in it' => ['wiki', 'wiki:deep:page', true],
            'the start page itself' => ['wiki', 'wiki', true],
            'an unrelated namespace' => ['wiki', 'playground:test', false],
            'anchored to the root' => ['^wiki:', 'wiki:syntax', true],
            'anchored, so not below another ns' => ['^wiki:', 'en:wiki:syntax', false],
            'alternation' => ['playground|sandbox', 'sandbox:test', true],
            'alternation matching neither' => ['playground|sandbox', 'wiki:syntax', false],
            'an exact page id' => ['^wiki:syntax$', 'wiki:syntax', true],
            'a sibling of that page' => ['^wiki:syntax$', 'wiki:syntax:sub', false],
            'a character class' => ['^[a-z]{2}:playground$', 'de:playground', true],
            'case insensitive by default' => ['playground', 'PlayGround:test', true],
            // an unanchored pattern is a substring match, which is the point:
            // it is what makes a bare namespace name cover every language prefix
            'unanchored also matches a prefix' => ['wiki', 'wikipedia:test', true],
        ];
    }

    /**
     * The case this pattern matching exists for: the translation plugin puts
     * every language in its own root namespace, so one exclusion has to cover
     * en:playground, jp:playground and any language added later.
     */
    public function testExclusionAcrossTranslationLanguages()
    {
        $pattern = '^[a-z]{2}:playground(:|$)';

        foreach (['en:playground', 'jp:playground', 'de:playground:sub'] as $id) {
            $record = $this->record(['id' => $id], ['ns_exclude' => $pattern]);
            $this->assertNull($record->toJson(), "$id should have been excluded");
        }

        foreach (['en:wiki:syntax', 'playground', 'en:playgrounds'] as $id) {
            $record = $this->record(['id' => $id], ['ns_exclude' => $pattern]);
            $this->assertNotNull($record->toJson(), "$id should have been logged");
        }
    }

    /**
     * The config manager rejects a pattern that does not compile, so this is
     * only reachable via a hand-edited local.php. Keep logging rather than
     * silently dropping every request.
     */
    public function testUncompilablePatternDoesNotStopLogging()
    {
        $record = $this->record([], ['ns_exclude' => '(unclosed']);

        $this->assertNotNull($record->toJson());
    }

    public function testPatternIsMatchedAgainstTheIdOnly()
    {
        $record = $this->record(
            ['id' => 'wiki:syntax', 'ua' => 'playground', 'query' => 'playground'],
            ['ns_exclude' => 'playground']
        );

        $this->assertNotNull($record->toJson());
    }

    /**
     * A record must never break the one-line-per-request structure of the log,
     * whatever the client sends.
     */
    public function testHostileValuesStayOnOneLine()
    {
        $json = $this->record([
            'ua' => "evil\"\t\r\nMozilla\\",
            'query' => "id=x\nfake",
        ])->toJson();

        $this->assertStringNotContainsString("\n", $json);
        $this->assertStringNotContainsString("\r", $json);
        $this->assertStringNotContainsString("\t", $json);

        $fields = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame("evil\"\t\r\nMozilla\\", $fields['ua']);
        $this->assertSame("id=x\nfake", $fields['query']);
    }

    public function testInvalidUtf8DoesNotLoseTheRecord()
    {
        $json = $this->record(['ua' => "bad\xB1\x31utf8"])->toJson();

        $this->assertNotNull($json);
        $fields = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $this->assertArrayHasKey('ua', $fields);
    }

    public function testMissingContextDoesNotWarn()
    {
        $record = new RequestRecord([], $this->options);

        $this->assertSame(
            ['id' => '', 'act' => '', 'user' => '', 'host' => '', 'query' => '', 'ua' => ''],
            $this->decode($record)
        );
        $this->assertSame('', $record->ip());
    }

    public function testMissingOptionsDoNotWarn()
    {
        $record = new RequestRecord($this->context, []);

        $this->assertSame(['id' => 'wiki:syntax', 'act' => 'show'], $this->decode($record));
        $this->assertSame('', $record->ip());
    }
}
