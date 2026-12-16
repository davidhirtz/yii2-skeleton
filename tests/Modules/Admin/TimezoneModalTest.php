<?php

declare(strict_types=1);

namespace Hirtz\Skeleton\Tests\Modules\Admin;

use Hirtz\Skeleton\Modules\Admin\TimezoneModal;
use Hirtz\Skeleton\Test\TestCase;
use Yii;

class TimezoneModalTest extends TestCase
{
    public function testOffsetIsTheApplicationTimeZoneNotAPinnedFormatterOne(): void
    {
        Yii::$app->getFormatter()->timeZone = 'Asia/Tokyo';

        $modal = (string)TimezoneModal::make()->getModal();

        self::assertStringContainsString('data-timezone-offset="0"', $modal);
    }
}
