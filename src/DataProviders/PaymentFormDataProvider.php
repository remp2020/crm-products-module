<?php

namespace Crm\ProductsModule\DataProviders;

use Crm\ApplicationModule\Models\DataProvider\DataProviderException;
use Crm\ApplicationModule\UI\Form;
use Crm\PaymentsModule\DataProviders\PaymentFormDataProviderInterface;

class PaymentFormDataProvider implements PaymentFormDataProviderInterface
{
    public function provide(array $params): Form
    {
        if (!isset($params['form'])) {
            throw new DataProviderException('missing [form] within data provider params');
        }
        if (!($params['form'] instanceof Form)) {
            throw new DataProviderException('invalid type of provided form: ' . get_class($params['form']));
        }

        return $params['form'];
    }

    public function paymentItems(array $params): array
    {
        if (!isset($params['values'])) {
            throw new DataProviderException('missing [values] within data provider params');
        }

        return [];
    }
}
