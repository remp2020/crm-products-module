<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class LinkOrdersToShippingAddressChangeRequests extends AbstractMigration
{
    public function up(): void
    {
        // Shop addresses were created without address change request (version). Create initial accepted version
        // for every shop address without one, so orders can link the concrete version of their shipping address.
        $this->execute(<<<SQL
            INSERT INTO address_change_requests (`type`, `user_id`, `address_id`, `first_name`, `last_name`, `company_name`, `street`, `number`, `city`, `zip`, `country_id`, `company_id`, `company_tax_id`, `company_vat_id`, `phone_number`, `status`, `created_at`, `updated_at`)
            SELECT addresses.type, addresses.user_id, addresses.id, addresses.first_name, addresses.last_name, addresses.company_name, addresses.street, addresses.number, addresses.city, addresses.zip, addresses.country_id, addresses.company_id, addresses.company_tax_id, addresses.company_vat_id, addresses.phone_number, 'accepted', addresses.created_at, addresses.updated_at
            FROM addresses
            WHERE addresses.type = 'shop'
              AND NOT EXISTS (
                SELECT 1 FROM address_change_requests
                WHERE address_change_requests.address_id = addresses.id
                  AND address_change_requests.status = 'accepted'
              )
        SQL);

        // Link each order to the accepted version last updated (accepted) before the order, consistent with
        // AddressChangeRequestsRepository::lastAcceptedForAddress(). If there is none, use the earliest one after.
        $this->execute(<<<SQL
            UPDATE orders
            SET orders.shipping_address_change_request_id = COALESCE(
                (
                    SELECT acr.id FROM address_change_requests acr
                    WHERE acr.address_id = orders.shipping_address_id
                      AND acr.status = 'accepted'
                      AND acr.updated_at <= orders.created_at
                    ORDER BY acr.updated_at DESC, acr.id DESC
                    LIMIT 1
                ),
                (
                    SELECT acr.id FROM address_change_requests acr
                    WHERE acr.address_id = orders.shipping_address_id
                      AND acr.status = 'accepted'
                    ORDER BY acr.updated_at ASC, acr.id ASC
                    LIMIT 1
                )
            )
            WHERE orders.shipping_address_id IS NOT NULL
              AND orders.shipping_address_change_request_id IS NULL
        SQL);
    }

    public function down(): void
    {
        $this->output->writeln('This is data migration. Down migration is not available.');
    }
}
