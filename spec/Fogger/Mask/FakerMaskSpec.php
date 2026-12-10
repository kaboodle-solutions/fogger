<?php

namespace spec\App\Fogger\Mask;

use App\Fogger\Mask\MaskStrategyInterface;
use Faker\Factory;
use PhpSpec\ObjectBehavior;
use Prophecy\Argument;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;

class FakerMaskSpec extends ObjectBehavior
{
    function let(CacheItemPoolInterface $cache)
    {
        $this->beConstructedWith(Factory::create('en_GB'), $cache);
    }

    function it_should_implement_mask_provider_interface()
    {
        $this->shouldHaveType(MaskStrategyInterface::class);
    }

    function it_should_supports_faker()
    {
        $this->supports('faker')->shouldBe(true);
        $this->supports('fakerunstored')->shouldBe(false);
    }

    function it_should_return_cached_substitution_for_known_value(
        CacheItemPoolInterface $cache,
        CacheItemInterface $item
    ) {
        $cache->getItem(Argument::type('string'))->willReturn($item);
        $item->get()->willReturn('cached@example.com');
        $item->isHit()->willReturn(true);

        $this->apply('jane@example.com')->shouldBe('cached@example.com');
    }

    function it_should_generate_and_cache_substitution_for_new_value(
        CacheItemPoolInterface $cache,
        CacheItemInterface $original,
        CacheItemInterface $substitution
    ) {
        $cache->getItem(Argument::type('string'))->willReturn($original, $substitution);
        $original->get()->willReturn(null);
        $original->isHit()->willReturn(false);
        $original->set(Argument::any())->willReturn($original);
        $substitution->isHit()->willReturn(false);
        $cache->save(Argument::any())->willReturn(true);

        $this->apply('jane@example.com')->shouldMatch('/^[^@\s]+@[^@\s]+\.[a-z]+$/');

        $original->set(Argument::that(function ($value) {
            return is_string($value) && false !== strpos($value, '@');
        }))->shouldHaveBeenCalled();
        $cache->save($substitution)->shouldHaveBeenCalled();
    }

    function it_should_ignore_null_value(CacheItemPoolInterface $cache)
    {
        $cache->getItem(Argument::any())->shouldNotBeCalled();

        $this->apply(null)->shouldBe(null);
    }

    function it_should_ignore_empty_string(CacheItemPoolInterface $cache)
    {
        $cache->getItem(Argument::any())->shouldNotBeCalled();

        $this->apply('')->shouldBe('');
    }
}
