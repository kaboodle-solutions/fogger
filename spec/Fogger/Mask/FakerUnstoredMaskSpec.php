<?php

namespace spec\App\Fogger\Mask;

use App\Fogger\Mask\MaskStrategyInterface;
use Faker\Factory;
use PhpSpec\ObjectBehavior;

class FakerUnstoredMaskSpec extends ObjectBehavior
{
    function let()
    {
        $this->beConstructedWith(Factory::create('en_GB'));
    }

    function it_should_implement_mask_provider_interface()
    {
        $this->shouldHaveType(MaskStrategyInterface::class);
    }

    function it_should_supports_fakerunstored()
    {
        $this->supports('fakerunstored')->shouldBe(true);
        $this->supports('faker')->shouldBe(false);
    }

    function it_should_generate_email_by_default()
    {
        $this->apply('jane@example.com')->shouldMatch('/^[^@\s]+@[^@\s]+\.[a-z]+$/');
    }

    function it_should_use_given_method_and_arguments()
    {
        $this->apply('12345', ['method' => 'numberBetween', 'arguments' => [7, 7]])->shouldBe('7');
    }

    function it_should_join_array_results_with_spaces()
    {
        $this->apply('dummyValue', ['method' => 'words', 'arguments' => [3]])
            ->shouldMatch('/^\S+ \S+ \S+$/');
    }

    function it_should_format_datetime_results()
    {
        $this->apply('2001-02-03 04:05:06', ['method' => 'dateTime'])
            ->shouldMatch('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/');
    }

    function it_should_support_optional_modifier()
    {
        // Weight 0 means the value is never generated, so the default is always returned.
        $this->apply('jane@example.com', ['modifier' => 'optional', 'modifierArguments' => [0, 'default']])
            ->shouldBe('default');
    }

    function it_should_ignore_null_value()
    {
        $this->apply(null)->shouldBe(null);
    }

    function it_should_ignore_empty_string()
    {
        $this->apply('')->shouldBe('');
    }
}
