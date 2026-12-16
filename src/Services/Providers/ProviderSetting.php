<?php

/**
 * @author Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Services\Providers;

class ProviderSetting
{
    public const TYPE_TEXT = 'text';
    public const TYPE_URL = 'url';
    public const TYPE_SECRET = 'secret';
    public const TYPE_NUMBER = 'number';
    public const TYPE_BOOL = 'bool';

    private string $key;
    private string $label;
    private string $type;
    private bool $required;
    /** @var mixed */
    private $default;
    private string $placeholder;
    private string $help;
    private ?int $maxLength;
    /** @var int|float|null */
    private $minimum;
    /** @var int|float|null */
    private $maximum;

    /**
     * @param mixed $default
     * @param int|float|null $minimum
     * @param int|float|null $maximum
     */
    public function __construct(
        string $key,
        string $label,
        string $type = self::TYPE_TEXT,
        bool $required = false,
        $default = '',
        string $placeholder = '',
        string $help = '',
        ?int $maxLength = null,
        $minimum = null,
        $maximum = null
    ) {
        if (trim($key) === '') {
            throw new \InvalidArgumentException('Provider setting key cannot be empty');
        }
        if (!in_array($type, [self::TYPE_TEXT, self::TYPE_URL, self::TYPE_SECRET, self::TYPE_NUMBER, self::TYPE_BOOL], true)) {
            throw new \InvalidArgumentException('Unsupported provider setting type: ' . $type);
        }
        $this->key = $key;
        $this->label = $label;
        $this->type = $type;
        $this->required = $required;
        $this->default = $default;
        $this->placeholder = $placeholder;
        $this->help = $help;
        $this->maxLength = $maxLength;
        $this->minimum = $minimum;
        $this->maximum = $maximum;
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function getDisplayLabel(): string
    {
        return $this->label;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function isRequired(): bool
    {
        return $this->required;
    }

    /** @return mixed */
    public function getDefaultValue()
    {
        return $this->default;
    }

    public function getPlaceholderText(): string
    {
        return $this->placeholder;
    }

    public function getHelpText(): string
    {
        return $this->help;
    }

    public function getMaximumLength(): ?int
    {
        return $this->maxLength;
    }

    /** @return int|float|null */
    public function getMinimumValue()
    {
        return $this->minimum;
    }

    /** @return int|float|null */
    public function getMaximumValue()
    {
        return $this->maximum;
    }

    public function isSecret(): bool
    {
        return $this->type === self::TYPE_SECRET;
    }
}
