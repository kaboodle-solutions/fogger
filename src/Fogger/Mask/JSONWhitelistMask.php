<?php

namespace App\Fogger\Mask;

use App\Fogger\Mask\Exception\InvalidMaskValueException;

final class JSONWhitelistMask extends AbstractMask
{
    /**
     * @param null|string $value
     * @param array $options
     * @return null|string
     * @throws InvalidMaskValueException
     */
    public function apply(?string $value, array $options = []): ?string
    {
        if ((null === $value) or ("" === $value )) {
            return $value;
        }

        $whitelist = $options['whitelist'] ?? [];

        // Decode objects as objects (not associative arrays) so the JSON type of the value and of
        // anything nested in it is kept: {} stays {}, [] stays [].
        $json = json_decode($value);

        if (JSON_ERROR_NONE !== json_last_error()) {
            // The value itself is never included: it may be personal data, and errors are
            // stored and shown by fogger:finish.
            throw new InvalidMaskValueException(
                sprintf('Mask %s requires a JSON value, got invalid JSON (%s)', $this->getMaskName(), json_last_error_msg())
            );
        }

        if (is_array($json)) {
            // A JSON list has no named fields to whitelist.
            return json_encode([]);
        }

        if (!is_object($json)) {
            throw new InvalidMaskValueException(
                sprintf('Mask %s requires a JSON object or array, got a JSON %s', $this->getMaskName(), strtolower(gettype($json)))
            );
        }

        $result = new \stdClass();
        foreach ($whitelist as $field) {
            $field = (string)$field;
            if (property_exists($json, $field)) {
                $result->{$field} = $json->{$field};
            }
        }

        return json_encode($result);
    }

    protected function getMaskName(): string
    {
        return 'jsonwhitelist';
    }
}
