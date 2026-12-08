<?php

namespace spec\App\Fogger\Mask;

use App\Fogger\Mask\Exception\RequiredOptionMissingException;
use App\Fogger\Mask\MaskStrategyInterface;
use PhpSpec\ObjectBehavior;

class EchoMaskSpec extends ObjectBehavior
{
    function it_should_implement_mask_provider_interface()
    {
        $this->shouldHaveType(MaskStrategyInterface::class);
    }

    function it_should_supports_echo()
    {
        $this->supports('echo')->shouldBe(true);
        $this->supports('wrongName')->shouldBe(false);
    }

    function it_should_replace_value_with_given_text()
    {
        $this->apply('dummyValue', ['text' => 'masked'])->shouldBe('masked');
    }

    function it_should_ignore_null_value()
    {
        $this->apply(null, ['text' => 'masked'])->shouldBe(null);
    }

    function it_should_replace_empty_string_with_given_text()
    {
        // Unlike the faker and JSON masks, echo does not pass empty strings through.
        $this->apply('', ['text' => 'masked'])->shouldBe('masked');
    }

    function it_should_require_text_option()
    {
        $this->shouldThrow(new RequiredOptionMissingException('Mask echo requires option "text" to be set'))
            ->during('apply', ['dummyValue']);
    }

    function it_should_require_text_option_even_for_null_value()
    {
        $this->shouldThrow(RequiredOptionMissingException::class)->during('apply', [null]);
    }
}
