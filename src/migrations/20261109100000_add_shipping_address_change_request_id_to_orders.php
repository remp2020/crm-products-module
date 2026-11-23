<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddShippingAddressChangeRequestIdToOrders extends AbstractMigration
{
    public function change(): void
    {
        $this->table('orders')
            ->addColumn('shipping_address_change_request_id', 'integer', [
                'null' => true,
                'after' => 'shipping_address_id',
            ])
            ->addForeignKey(
                'shipping_address_change_request_id',
                'address_change_requests',
                'id',
            )
            ->update();
    }
}
