<?php
declare(strict_types=1);

namespace App\View\Helper;

use Cake\I18n\Number;
use Cake\View\Helper;

/**
 * Effort helper
 *
 * Renders hours with two decimals in the current locale (de_DE: 0,50).
 * Nothing is rounded to quarter hours: the invoice bills the tracked time as
 * it is, so the displayed hours must not differ from it.
 */
class EffortHelper extends Helper
{
    /**
     * Hours with two decimals, no rounding.
     *
     * @param float|int|null $hours The hours.
     * @return string
     */
    public function hours(float|int|null $hours): string
    {
        if ($hours === null) {
            return '';
        }

        return Number::precision($hours, 2);
    }
}
