<?php

namespace App\Fogger\Mask;

use App\Fogger\Mask\Exception\RequiredOptionMissingException;

final class EchoMask extends AbstractMask
{
    /**
     * @param null|string $value
     * @param array $options
     * @return null|string
     * @throws RequiredOptionMissingException
     */
    public function apply(?string $value, array $options = []): ?string
    {
        // Checked before the null check so a config mistake is reported even if the first
        // values in the column happen to be null.
        if (!array_key_exists('text', $options)) {
            throw new RequiredOptionMissingException(
                sprintf('Mask %s requires option "text" to be set', $this->getMaskName())
            );
        }

        if (null === $value) {
            return $value;
        }

        return $options['text'];
    }

    protected function getMaskName(): string
    {
        return 'echo';
    }
}
