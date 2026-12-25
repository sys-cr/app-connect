<?php
// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 Bodo Steffen
// Additional terms under GPL-3.0 section 7: see SUPPLEMENTAL-TERMS.txt

declare(strict_types=1);

namespace AppConnect\Tests\Unit;

use AppConnect\Settings\OperatorConfig;
use PHPUnit\Framework\TestCase;

/** Values of the configuration section the plugin takes as they are. */
final class OperatorConfigValuesTest extends TestCase
{
    public function testADayCountIsAWholeNumberFromZeroTo3650(): void
    {
        foreach (['0', '90', ' 180 ', '3650'] as $value) {
            self::assertTrue(OperatorConfig::isDayCount($value), $value);
        }
        foreach (['-1', '3651', '12.5', '', 'none', '1e3'] as $value) {
            self::assertFalse(OperatorConfig::isDayCount($value), $value);
        }
        self::assertFalse(OperatorConfig::isDayCount(90));
    }
}
