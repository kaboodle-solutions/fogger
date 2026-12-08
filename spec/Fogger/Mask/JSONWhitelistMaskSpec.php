<?php

namespace spec\App\Fogger\Mask;

use App\Fogger\Mask\Exception\InvalidMaskValueException;
use App\Fogger\Mask\MaskStrategyInterface;
use PhpSpec\ObjectBehavior;

class JSONWhitelistMaskSpec extends ObjectBehavior
{
    function it_should_implement_mask_provider_interface()
    {
        $this->shouldHaveType(MaskStrategyInterface::class);
    }

    function it_should_supports_jsonwhitelist()
    {
        $this->supports('jsonwhitelist')->shouldBe(true);
        $this->supports('wrongName')->shouldBe(false);
    }

    function it_should_keep_only_whitelisted_fields()
    {
        $this->apply(
            '{"name":"Jane Example","email":"jane@example.com","plan":"gold","nested":{"a":1}}',
            ['whitelist' => ['plan', 'nested']]
        )->shouldBe('{"plan":"gold","nested":{"a":1}}');
    }

    function it_should_keep_types_of_whitelisted_values()
    {
        $this->apply(
            '{"meta":{},"tags":[],"list":[1,2],"count":3,"flag":false,"email":"jane@example.com"}',
            ['whitelist' => ['meta', 'tags', 'list', 'count', 'flag']]
        )->shouldBe('{"meta":{},"tags":[],"list":[1,2],"count":3,"flag":false}');
    }

    function it_should_ignore_whitelisted_fields_missing_from_value()
    {
        $this->apply('{"plan":"gold"}', ['whitelist' => ['plan', 'missing']])->shouldBe('{"plan":"gold"}');
    }

    function it_should_keep_whitelisted_fields_with_null_value()
    {
        $this->apply('{"plan":null,"email":"jane@example.com"}', ['whitelist' => ['plan']])
            ->shouldBe('{"plan":null}');
    }

    function it_should_return_empty_object_when_no_fields_match()
    {
        $this->apply('{"email":"jane@example.com"}', ['whitelist' => ['plan']])->shouldBe('{}');
    }

    function it_should_return_empty_object_when_whitelist_is_not_given()
    {
        $this->apply('{"email":"jane@example.com"}')->shouldBe('{}');
    }

    function it_should_return_empty_array_for_json_list()
    {
        $this->apply('["jane@example.com"]', ['whitelist' => ['0']])->shouldBe('[]');
    }

    function it_should_fail_on_invalid_json_without_revealing_the_value()
    {
        $this->shouldThrow(
            new InvalidMaskValueException('Mask jsonwhitelist requires a JSON value, got invalid JSON (Syntax error)')
        )->during('apply', ['not json, jane@example.com', ['whitelist' => ['email']]]);
    }

    function it_should_fail_on_json_scalar_without_revealing_the_value()
    {
        $this->shouldThrow(
            new InvalidMaskValueException('Mask jsonwhitelist requires a JSON object or array, got a JSON string')
        )->during('apply', ['"jane@example.com"', ['whitelist' => ['email']]]);
    }

    function it_should_ignore_null_value()
    {
        $this->apply(null, ['whitelist' => ['plan']])->shouldBe(null);
    }

    function it_should_ignore_empty_string()
    {
        $this->apply('', ['whitelist' => ['plan']])->shouldBe('');
    }
}
