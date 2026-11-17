<?php

namespace Crm\ProductsModule\Helpers;

use Nette\Localization\Translator;
use Nette\Utils\Html;

/**
 * Shared rendering of order / payment status labels in admin (colored icon + text, raw status in title).
 * Hollow icon marks a status that is still in progress, filled icon a final one.
 */
final class StatusLabel
{
    public static function translate(Translator $translator, string $translationKey, string $fallback): string
    {
        $label = (string) $translator->translate($translationKey);
        return $label === $translationKey ? $fallback : $label;
    }

    public static function render(?string $status, string $label, string $colorClass, bool $inProgress): Html
    {
        $iconStyle = $inProgress ? 'fa-regular' : 'fa-solid';
        return Html::el('span', ['title' => $status, 'style' => 'white-space: nowrap;'])
            ->addHtml(Html::el('i', ['class' => "{$iconStyle} fa-circle {$colorClass}", 'aria-hidden' => 'true']))
            ->addText(' ' . $label);
    }
}
