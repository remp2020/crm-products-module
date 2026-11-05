<?php

declare(strict_types=1);

namespace Crm\ProductsModule\Tests;

use Crm\ApplicationModule\UI\Form;
use Crm\PaymentsModule\Models\Gateways\BankTransfer;
use Crm\PaymentsModule\Repositories\PaymentItemsRepository;
use Crm\PaymentsModule\Repositories\PaymentsRepository;
use Crm\ProductsModule\Forms\CheckoutFormFactory;
use Crm\ProductsModule\Models\PaymentItem\ProductPaymentItem;
use Crm\ProductsModule\Repositories\DistributionCentersRepository;
use Crm\ProductsModule\Repositories\OrdersRepository;
use Crm\ProductsModule\Repositories\ProductsRepository;
use Crm\UsersModule\Models\Auth\UserAuthenticator;
use Crm\UsersModule\Repositories\AddressesRepository;
use Crm\UsersModule\Repositories\UsersRepository;
use Nette\Database\Table\ActiveRow;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use Nette\Security\User;
use Nette\Utils\DateTime;
use Nette\Utils\Json;

class CheckoutFormFactoryTest extends BaseTestCase
{
    private CheckoutFormFactory $checkoutFormFactory;
    private ActiveRow $product;

    protected function requiredRepositories(): array
    {
        return [
            ...parent::requiredRepositories(),
            ProductsRepository::class,
            DistributionCentersRepository::class,
            OrdersRepository::class,
            PaymentItemsRepository::class,
            AddressesRepository::class,
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->getRepository(DistributionCentersRepository::class)->add('test_center', 'Test center');
        $this->product = $this->insertProduct('test-product', 10);

        $user = $this->getRepository(UsersRepository::class)->add('jane.doe@example.com', 'secret123');
        $this->inject(User::class)->login($this->inject(UserAuthenticator::class)->getIdentity($user));
    }

    protected function tearDown(): void
    {
        $this->inject(User::class)->logout(true);
        parent::tearDown();
    }

    public function testSubmittedCartDifferentFromSessionCartIsRejected(): void
    {
        $sessionCart = [$this->product->id => 2];
        $form = $this->createCheckoutForm($sessionCart, Json::encode([$this->product->id => 99]));
        $savedPayment = null;
        $this->checkoutFormFactory->onSave = function (ActiveRow $payment) use (&$savedPayment) {
            $savedPayment = $payment;
        };

        $this->submitForm($form, $this->checkoutValues(Json::encode($sessionCart)));

        $this->assertCount(1, $form->getErrors());
        $this->assertSame(Json::encode($sessionCart), $form['cart']->getValue());
        $this->assertNull($savedPayment);
        $this->assertSame(0, $this->getRepository(PaymentsRepository::class)->totalCount());
    }

    public function testPaymentItemsAreBuiltFromSessionCart(): void
    {
        $sessionCart = [$this->product->id => 2];
        $form = $this->createCheckoutForm($sessionCart, Json::encode($sessionCart));
        $savedPayment = null;
        $this->checkoutFormFactory->onSave = function (ActiveRow $payment) use (&$savedPayment) {
            $savedPayment = $payment;
        };

        $this->submitForm($form, $this->checkoutValues(Json::encode($sessionCart)));

        $this->assertSame([], $form->getErrors());
        $this->assertNotNull($savedPayment);
        $this->assertSame(20.0, $savedPayment->amount);
        $paymentItems = $savedPayment->related('payment_items');
        $this->assertCount(1, $paymentItems);
        $paymentItem = $paymentItems->fetch();
        $this->assertSame(ProductPaymentItem::TYPE, $paymentItem->type);
        $this->assertSame($this->product->id, $paymentItem->product_id);
        $this->assertSame(2, $paymentItem->count);
        $this->assertSame(1, $savedPayment->related('orders')->count('*'));
    }

    public function testFreeCartProductsAreAddedWithZeroPrice(): void
    {
        $freeProduct = $this->insertProduct('free-product', 3);
        $sessionCart = [$this->product->id => 1];
        $sessionCartFree = [$freeProduct->id => 2];
        $form = $this->createCheckoutForm($sessionCart, Json::encode($sessionCart), $sessionCartFree);
        $savedPayment = null;
        $this->checkoutFormFactory->onSave = function (ActiveRow $payment) use (&$savedPayment) {
            $savedPayment = $payment;
        };

        $this->submitForm($form, $this->checkoutValues(Json::encode($sessionCart), Json::encode($sessionCartFree)));

        $this->assertSame([], $form->getErrors());
        $this->assertSame(10.0, $savedPayment->amount);
        $freeItem = $savedPayment->related('payment_items')->where('product_id', $freeProduct->id)->fetch();
        $this->assertSame(2, $freeItem->count);
        $this->assertSame(0.0, $freeItem->amount);
        $this->assertSame(2, $savedPayment->related('payment_items')->count('*'));
    }

    private function createCheckoutForm(array $sessionCart, string $postedCart, array $sessionCartFree = []): Form
    {
        $request = new Request(new UrlScript('http://shop.example.com/checkout'), post: ['cart' => $postedCart], method: 'POST');
        $requestServiceName = $this->container->findByType(Request::class)[0];
        $this->container->removeService($requestServiceName);
        $this->container->addService($requestServiceName, $request);

        $this->checkoutFormFactory = $this->inject(CheckoutFormFactory::class);
        $this->checkoutFormFactory->addPaymentGateway(BankTransfer::GATEWAY_CODE, 'Bank transfer');

        return $this->checkoutFormFactory->create($sessionCart, $sessionCartFree);
    }

    private function insertProduct(string $code, float $price): ActiveRow
    {
        return $this->getRepository(ProductsRepository::class)->insert([
            'name' => $code,
            'code' => $code,
            'user_label' => $code,
            'vat' => '20.0',
            'price' => $price,
            'stock' => 10,
            'shop' => true,
            'bundle' => false,
            'has_delivery' => false,
            'distribution_center' => 'test_center',
            'created_at' => new DateTime(),
            'updated_at' => new DateTime(),
        ]);
    }

    private function submitForm(Form $form, array $values): void
    {
        foreach ($form->onSuccess as $handler) {
            $handler($form, $values);
        }
    }

    private function checkoutValues(string $submittedCart, string $submittedCartFree = '[]'): array
    {
        return [
            'cart' => $submittedCart,
            'cart_free' => $submittedCartFree,
            'postal_fee' => '',
            'action' => 'checkout',
            'payment_gateway' => BankTransfer::GATEWAY_CODE,
            'user' => ['email' => 'jane.doe@example.com'],
            'invoice' => ['add_invoice' => false, 'same_shipping' => false],
            'note' => null,
        ];
    }
}
