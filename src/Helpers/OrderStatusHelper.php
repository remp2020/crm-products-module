<?php

namespace Crm\ProductsModule\Helpers;

use Crm\ProductsModule\Repositories\OrdersRepository;
use Latte\ContentType;
use Latte\Runtime\FilterInfo;
use Nette\Localization\Translator;
use Nette\Utils\Html;

/**
 * Latte filter `orderStatus` - translated order status with a colored icon (raw status code in title).
 *
 * Usage: {$order->status|orderStatus}
 */
class OrderStatusHelper
{
    private const COLORS = [
        OrdersRepository::STATUS_NEW => 'text-muted',
        OrdersRepository::STATUS_PAID => 'text-info',
        OrdersRepository::STATUS_PENDING => 'text-primary',
        OrdersRepository::STATUS_CONFIRMED => 'text-primary',
        OrdersRepository::STATUS_SENT => 'text-success',
        OrdersRepository::STATUS_DELIVERED => 'text-success',
        OrdersRepository::STATUS_IMPORTED => 'text-muted',
        OrdersRepository::STATUS_NOT_SENT => 'text-warning',
        OrdersRepository::STATUS_RETURNED => 'text-danger',
        OrdersRepository::STATUS_PAYMENT_FAILED => 'text-danger',
        OrdersRepository::STATUS_PAYMENT_REFUNDED => 'text-danger',
        'fail' => 'text-danger',
    ];

    private const IN_PROGRESS = [
        OrdersRepository::STATUS_NEW,
        OrdersRepository::STATUS_PAID,
        OrdersRepository::STATUS_PENDING,
        OrdersRepository::STATUS_CONFIRMED,
        OrdersRepository::STATUS_SENT,
        OrdersRepository::STATUS_NOT_SENT,
    ];

    public function __construct(
        private readonly Translator $translator,
    ) {
    }

    public function process(FilterInfo $filterInfo, ?string $status): Html
    {
        $filterInfo->contentType = ContentType::Html;
        return StatusLabel::render($status, $this->label((string) $status), self::COLORS[$status] ?? 'text-muted', in_array($status, self::IN_PROGRESS, true));
    }

    /**
     * Translated order status as plain text (raw status if translation is missing).
     */
    public function label(string $status): string
    {
        return StatusLabel::translate($this->translator, 'products.data.orders.statuses.' . str_replace('-', '_', $status), $status);
    }
}
