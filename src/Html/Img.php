<?php

declare(strict_types=1);

namespace Hirtz\Skeleton\Html;

use Hirtz\Skeleton\Html\Base\VoidTag;
use Hirtz\Skeleton\Html\Traits\TagImageAttributesTrait;
use Override;

class Img extends VoidTag
{
    use TagImageAttributesTrait {
        srcset as private srcsetAttribute;
    }

    /**
     * @var array<string, mixed>
     */
    protected array $attributes = [
        'alt' => '',
    ];

    public function alt(string $alt): static
    {
        return $this->attribute('alt', $alt);
    }

    public function fetchPriority(?string $fetchPriority): static
    {
        return $this->attribute('fetchpriority', $fetchPriority);
    }

    public function loading(?string $loading): static
    {
        return $this->attribute('loading', $loading);
    }

    /**
     * A single URL becomes `src` unless one is set; a `<source>` keeps it as `srcset`.
     *
     * @param array<int|string, string>|string $srcset
     */
    public function srcset(array|string $srcset): static
    {
        if (is_array($srcset) && count($srcset) === 1 && !array_key_exists('src', $this->attributes)) {
            return $this->src(reset($srcset));
        }

        return $this->srcsetAttribute($srcset);
    }

    #[Override]
    protected function getTagName(): string
    {
        return 'img';
    }
}
