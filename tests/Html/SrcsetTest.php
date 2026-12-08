<?php

declare(strict_types=1);

namespace Hirtz\Skeleton\Tests\Html;

use Hirtz\Skeleton\Html\Img;
use Hirtz\Skeleton\Html\Source;
use Hirtz\Skeleton\Test\TestCase;

class SrcsetTest extends TestCase
{
    public function testASingleUrlIsTheImagesSrc(): void
    {
        self::assertSame('<img src="/xs/a.jpg" alt="">', Img::make()->srcset([400 => '/xs/a.jpg'])->render());
    }

    public function testASingleUrlKeepsAnImagesSrc(): void
    {
        self::assertSame(
            '<img src="/a.jpg" srcset="/xs/a.jpg 400w" alt="">',
            Img::make()->src('/a.jpg')->srcset([400 => '/xs/a.jpg'])->render()
        );
    }

    public function testASingleUrlStaysTheSourcesSrcset(): void
    {
        self::assertSame(
            '<source type="image/webp" srcset="/xs/a.webp 400w">',
            Source::make()->srcset([400 => '/xs/a.webp'])->type('image/webp')->render()
        );
    }

    public function testSeveralUrlsAreASrcset(): void
    {
        self::assertSame(
            '<img srcset="/xs/a.jpg 400w,/md/a.jpg 2x" alt="">',
            Img::make()->srcset([400 => '/xs/a.jpg', '2x' => '/md/a.jpg'])->render()
        );
    }
}
