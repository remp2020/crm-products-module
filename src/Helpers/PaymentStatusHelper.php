<?php

namespace Crm\ProductsModule\Helpers;

use Crm\PaymentsModule\Models\Payment\PaymentStatusEnum;
use Latte\ContentType;
use Latte\Runtime\FilterInfo;
use Nette\Localization\Translator;
use Nette\Utils\Html;

/**
 * Latte filter `orderPaymentStatus` - translated payment status of an order with a colored icon
 * (raw status code in title). Used next to `orderStatus` in orders listing.
 *
 * Usage: {$order->payment->status|orderPaymentStatus}
 */
class PaymentStatusHelper
{
    private const COLORS = [
        PaymentStatusEnum::Form->value => 'text-info',
        PaymentStatusEnum::Paid->value => 'text-success',
        PaymentStatusEnum::Prepaid->value => 'text-success',
        PaymentStatusEnum::Imported->value => 'text-success',
        PaymentStatusEnum::Authorized->value => 'text-info',
        PaymentStatusEnum::Fail->value => 'text-danger',
        PaymentStatusEnum::Timeout->value => 'text-danger',
        PaymentStatusEnum::Refund->value => 'text-warning',
    ];

    private const IN_PROGRESS = [
        PaymentStatusEnum::Form->value,
        PaymentStatusEnum::Authorized->value,
    ];

    public function __construct(
        private readonly Translator $translator,
    ) {
    }

    public function process(FilterInfo $filterInfo, ?string $status): Html
    {
        $filterInfo->contentType = ContentType::Html;
        $label = StatusLabel::translate($this->translator, 'products.data.orders.payment_statuses.' . $status, (string) $status);
        return StatusLabel::render($status, $label, self::COLORS[$status] ?? 'text-muted', in_array($status, self::IN_PROGRESS, true));
    }
}
