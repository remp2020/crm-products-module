<?php

namespace Crm\ProductsModule\Repositories;

use Crm\ApplicationModule\Hermes\HermesMessage;
use Crm\ApplicationModule\Models\Database\Repository;
use Crm\ApplicationModule\Repositories\AuditLogRepository;
use Crm\ApplicationModule\Repositories\CacheRepository;
use Crm\ProductsModule\Events\NewOrderEvent;
use Crm\ProductsModule\Events\OrderStatusChangeEvent;
use Crm\UsersModule\Repositories\AddressChangeRequestsRepository;
use Crm\UsersModule\Repositories\AddressesRepository;
use League\Event\Emitter;
use Nette\Database\Explorer;
use Nette\Database\Table\ActiveRow;
use Nette\Utils\DateTime;
use Tracy\Debugger;

class OrdersRepository extends Repository
{
    const string STATUS_NEW = 'new'; // order was creates
    const string STATUS_PAID = 'paid'; // order was paid (finished payment)
    const string STATUS_PENDING = 'pending'; // order was sent to distribution center
    const string STATUS_CONFIRMED = 'confirmed'; // order was registered to distribution center
    const string STATUS_SENT = 'sent'; // order was sent to user from distribution center
    const string STATUS_DELIVERED = 'delivered'; // order was delivered to user
    const string STATUS_RETURNED = 'returned'; // order was returned to distribution center
    const string STATUS_NOT_SENT = 'not-sent'; // communication with distribution center failed
    const string STATUS_PAYMENT_FAILED = 'payment-failed'; // payment failed
    const string STATUS_PAYMENT_REFUNDED = 'payment-refunded'; // payment was refunded
    const string STATUS_IMPORTED = 'imported'; // imported payment paid in 3rd party system

    protected $tableName = 'orders';

    public function __construct(
        Explorer $database,
        AuditLogRepository $auditLogRepository,
        private readonly CacheRepository $cacheRepository,
        private readonly Emitter $emitter,
        private readonly \Tomaj\Hermes\Emitter $hermesEmitter,
        private readonly AddressChangeRequestsRepository $addressChangeRequestsRepository,
        private readonly AddressesRepository $addressesRepository,
    ) {
        parent::__construct($database);
        $this->auditLogRepository = $auditLogRepository;
    }

    final public function all()
    {
        return $this->getTable()->order('created_at DESC');
    }

    final public function add(
        $paymentId,
        $shippingAddressId,
        $licenceAddressId,
        $billingAddressId,
        $postalFee,
        $note = null,
        $additionalColumns = [],
        ?int $shippingAddressChangeRequestId = null,
    ) {
        if ($shippingAddressChangeRequestId === null && $shippingAddressId !== null) {
            $shippingAddress = $this->addressesRepository->find($shippingAddressId);
            if ($shippingAddress) {
                $shippingAddressChangeRequestId = $this->lastAcceptedAddressChangeRequest($shippingAddress)?->id;
            }
        }

        $order = $this->insert(array_merge([
            'payment_id' => $paymentId,
            'shipping_address_id' => $shippingAddressId,
            'shipping_address_change_request_id' => $shippingAddressChangeRequestId,
            'licence_address_id' => $licenceAddressId,
            'billing_address_id' => $billingAddressId,
            'postal_fee_id' => $postalFee ? $postalFee->id : null,
            'note' => $note,
            'status' => static::STATUS_NEW,
            'created_at' => new \DateTime(),
            'updated_at' => new \DateTime(),
        ], $additionalColumns));

        $this->emitter->emit(new NewOrderEvent($order));
        $this->hermesEmitter->emit(new HermesMessage('new-order', [
            'order_id' => $order->id,
        ]));

        return $order;
    }

    final public function setShippingAddress(ActiveRow &$order, ActiveRow $address): bool
    {
        return $this->update($order, [
            'shipping_address_id' => $address->id,
            'shipping_address_change_request_id' => $this->lastAcceptedAddressChangeRequest($address)?->id,
        ]);
    }

    final public function shippingAddress(ActiveRow $order): ?ActiveRow
    {
        return $order->ref('address_change_requests', 'shipping_address_change_request_id')
            ?? $order->ref('addresses', 'shipping_address_id');
    }

    private function lastAcceptedAddressChangeRequest(ActiveRow $address): ?ActiveRow
    {
        $changeRequest = $this->addressChangeRequestsRepository->lastAcceptedForAddress($address->id);
        if (!$changeRequest) {
            Debugger::log(
                "Shipping address ID [{$address->id}] has no accepted address change request. ",
                Debugger::ERROR,
            );
            return null;
        }

        return $changeRequest;
    }

    final public function update(ActiveRow &$row, $data)
    {
        $statusChanged = false;
        $data['updated_at'] = new \DateTime();
        if (isset($data['status']) && $row->status !== $data['status']) {
            $statusChanged = true;
        }

        $result = parent::update($row, $data);

        if ($statusChanged) {
            $this->emitter->emit(new OrderStatusChangeEvent($row));
            $this->hermesEmitter->emit(new HermesMessage('order-status-change', [
                'order_id' => $row->id,
                'order_status' => $data['status'],
            ]), HermesMessage::PRIORITY_DEFAULT);
        }

        return $result;
    }

    final public function getStatusPairs()
    {
        return [
            self::STATUS_NEW => self::STATUS_NEW,
            self::STATUS_PAID => self::STATUS_PAID,
            self::STATUS_PENDING => self::STATUS_PENDING,
            self::STATUS_CONFIRMED => self::STATUS_CONFIRMED,
            self::STATUS_SENT => self::STATUS_SENT,
            self::STATUS_DELIVERED => self::STATUS_DELIVERED,
            self::STATUS_RETURNED => self::STATUS_RETURNED,
            self::STATUS_NOT_SENT => self::STATUS_NOT_SENT,
        ];
    }

    final public function findByPayment($payment)
    {
        return $this->getTable()->where(['payment_id' => $payment->id])->fetch();
    }

    final public function getByUser($userId, $status = [])
    {
        $orders = $this->getTable()->where(['payment.user_id' => $userId])->order('created_at DESC');
        if (!empty($status)) {
            $orders->where(['orders.status' => (array)$status]);
        }

        return $orders;
    }

    final public function hasOrderAfter(int $userId, DateTime $after): bool
    {
        return $this->getTable()
                ->where([
                    'payment.user_id' => $userId,
                    'orders.created_at > ?' => $after,
                ])
                ->count('*') > 0;
    }

    final public function totalCount($allowCached = false, $forceCacheUpdate = false): int
    {
        $callable = function () {
            return parent::totalCount();
        };
        if ($allowCached) {
            return (int) $this->cacheRepository->loadAndUpdate(
                'orders_count',
                $callable,
                DateTime::from(CacheRepository::REFRESH_TIME_5_MINUTES),
                $forceCacheUpdate,
            );
        }
        return $callable();
    }
}
