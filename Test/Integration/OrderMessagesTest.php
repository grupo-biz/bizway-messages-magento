<?php

declare(strict_types=1);

namespace Bizway\Messages\Test\Integration;

use Bizway\Messages\Model\Api\Client;
use Bizway\Messages\Model\Config;
use Bizway\Messages\Model\Consent;
use Bizway\Messages\Model\DeliveryStatus;
use Bizway\Messages\Model\ResourceModel\Message;
use Bizway\Messages\Model\Sender;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\ClientFactory;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Address;
use Magento\Sales\Model\Order\Payment;
use PHPUnit\Framework\TestCase;

/**
 * From a change of status to the request, on a real database and with a simulated API.
 */
class OrderMessagesTest extends TestCase
{
    private const ACCEPTED = '11111111-1111-4111-8111-111111111111';

    private ObjectManager $objects;
    private MockHandler $answers;
    private array $requests = [];

    protected function setUp(): void
    {
        $this->objects = ObjectManager::getInstance();
        $this->db()->beginTransaction();
        $this->db()->delete('bizway_messages_message');
        $this->answers = new MockHandler();
        $this->requests = [];
        $this->set('connection/enabled', '1');
        $this->set('connection/api_key', $this->objects->get(EncryptorInterface::class)->encrypt('wsk_test'));
        $this->set('connection/number', '{"id":"s_official","official":true}');
        $this->set('connection/site', null);
        $this->set('consent/mode', Config::CONSENT_CHECKOUT);
        // The notes are written in the language of the order's store.
        foreach (['default', '1'] as $store) {
            $this->objects->get(MutableScopeConfigInterface::class)->setValue('general/locale/code', 'en_US', 'store', $store);
        }
        $this->set('messages/phone_field', 'telephone');
        $this->set('messages/by_status', json_encode([
            [
                'status' => 'processing',
                'template' => ['name' => 'order_paid', 'language' => 'pt_BR', 'values' => ['first_name', 'order', 'tracking']],
                'text' => 'Hi {first_name}! Order {order}, {total}.',
            ],
            ['status' => 'complete', 'template' => ['name' => 'order_shipped', 'language' => 'pt_BR', 'values' => []]],
        ]));
    }

    protected function tearDown(): void
    {
        $this->db()->rollBack();
    }

    public function testOfficialNumberSendsTheTemplateOnce(): void
    {
        $order = $this->order();
        $this->assertSame([], $this->rows(), 'pending has no message');

        $this->changeStatus($order, 'processing');
        $order->setStatus('processing')->save();
        $this->changeStatus($order, 'pending');
        $this->changeStatus($order, 'processing');
        $this->assertCount(1, $this->rows());

        $this->answers->append(new Response(202, [], json_encode(['id' => self::ACCEPTED])));
        $this->send();
        $this->send();

        $this->assertCount(1, $this->requests);
        $request = $this->requests[0]['request'];
        $this->assertSame('/v1/messages/template', $request->getUri()->getPath());
        $this->assertSame('Bearer wsk_test', $request->getHeaderLine('Authorization'));
        $this->assertSame($this->rows()[0]['idempotency_key'], $request->getHeaderLine('Idempotency-Key'));
        $this->assertSame([
            'sessionId' => 's_official',
            'to' => '5511987654321',
            'name' => 'order_paid',
            'languageCode' => 'pt_BR',
            'bodyParams' => ['Ana Maria', $order->getIncrementId(), '-'],
        ], json_decode((string)$request->getBody(), true));
        $row = $this->rows()[0];
        $this->assertSame(['accepted', null, '+5511*****4321', self::ACCEPTED], [$row['state'], $row['request'], $row['phone'], $row['api_message_id']]);
        $this->assertSame('WhatsApp message sent for the status "Processing".', $this->lastNote($order));
    }

    public function testAKeyFromTheEnvironmentIsUsedAsItIs(): void
    {
        $this->set('connection/api_key', 'wsk_from_env');
        $this->changeStatus($this->order(), 'processing');
        $this->answers->append(new Response(202, [], json_encode(['id' => self::ACCEPTED])));
        $this->send();
        $this->assertSame('Bearer wsk_from_env', $this->requests[0]['request']->getHeaderLine('Authorization'));
    }

    public function testOtherNumbersSendTheText(): void
    {
        $this->set('connection/number', '{"id":"s_qr","official":false}');
        $order = $this->order();
        $this->changeStatus($order, 'processing');
        $this->answers->append(new Response(202, [], json_encode(['id' => self::ACCEPTED])));
        $this->send();
        $this->assertSame('/v1/messages/text', $this->requests[0]['request']->getUri()->getPath());
        $text = json_decode((string)$this->requests[0]['request']->getBody(), true)['text'];
        $this->assertStringStartsWith('Hi Ana Maria! Order ' . $order->getIncrementId() . ', ', $text);
        $this->assertStringContainsString('150', $text);

        $this->changeStatus($order, 'complete');
        $this->send();
        $this->assertSame(['failed', 'NOT_CONFIGURED'], $this->stateOf('complete'), 'a template is no message for this number');
    }

    public function testWithoutAgreementNothingIsSent(): void
    {
        $order = $this->order(agreed: false);
        $this->changeStatus($order, 'processing');
        $this->send();
        $this->assertSame(['skipped', 'NO_CONSENT'], $this->stateOf('processing'));
        $this->assertSame(0, $this->messages()->sendAgain([(int)$this->rows()[0]['message_id']]), 'cannot be forced');

        $this->set('consent/mode', Config::CONSENT_ELSEWHERE);
        $this->changeStatus($order, 'complete');
        $this->assertSame(['waiting', null], $this->stateOf('complete'));
        $this->assertSame([], $this->requests);
    }

    public function testOffMeansNothingIsQueued(): void
    {
        $this->set('connection/enabled', '0');
        $this->changeStatus($this->order(), 'processing');
        $this->assertSame([], $this->rows());
    }

    public function testNoAnswerIsTriedAgainWithTheSameRequest(): void
    {
        $order = $this->order();
        $this->changeStatus($order, 'processing');
        $this->answers->append(new ConnectException('down', new Request('POST', '/')));
        $this->send();
        $this->assertSame(['waiting', 'NO_ANSWER'], $this->stateOf('processing'));
        $this->send();
        $this->assertCount(1, $this->requests, 'waits before the next try');

        // The order changes meanwhile: the repeat still has to be the same request.
        $order->setCustomerFirstname('Other')->save();
        $this->makeDue();
        $this->answers->append(new Response(200, [], json_encode(['id' => self::ACCEPTED])));
        $this->send();
        $this->assertSame((string)$this->requests[0]['request']->getBody(), (string)$this->requests[1]['request']->getBody());
        $this->assertSame(
            $this->requests[0]['request']->getHeaderLine('Idempotency-Key'),
            $this->requests[1]['request']->getHeaderLine('Idempotency-Key')
        );
        $this->assertSame(['accepted', null], $this->stateOf('processing'));
    }

    public function testAPageInsteadOfJsonIsNoAnswer(): void
    {
        $this->changeStatus($this->order(), 'processing');
        $this->answers->append(new Response(200, [], '<html>maintenance</html>'));
        $this->send();
        $this->assertSame(['waiting', 'NO_ANSWER'], $this->stateOf('processing'));
    }

    public function testOneProblemWithTheKeyIsOneRequest(): void
    {
        $this->changeStatus($this->order(), 'processing');
        $this->changeStatus($this->order(), 'processing');
        $this->answers->append(new Response(401, [], '{"code":"API_KEY_INVALID"}'));
        $this->send();
        $this->assertCount(1, $this->requests);
        $this->assertSame('API_KEY_INVALID', $this->rows()[0]['reason']);
        $this->assertSame('waiting', $this->rows()[0]['state']);
    }

    public function testARefusedMessageFailsAndTheNextOneGoes(): void
    {
        $first = $this->order();
        $this->changeStatus($first, 'processing');
        $this->changeStatus($this->order(), 'processing');
        $this->answers->append(
            new Response(422, [], '{"code":"CAPABILITY_NOT_SUPPORTED"}'),
            new Response(202, [], json_encode(['id' => self::ACCEPTED]))
        );
        $this->send();
        $this->assertSame(['failed', 'accepted'], array_column($this->rows(), 'state'));
        $this->assertStringContainsString('CAPABILITY_NOT_SUPPORTED', $this->lastNote($first));

        $old = $this->rows()[0];
        $this->assertSame(1, $this->messages()->sendAgain([(int)$old['message_id']]));
        $this->assertSame('waiting', $this->rows()[0]['state']);
        $this->assertNotSame($old['idempotency_key'], $this->rows()[0]['idempotency_key']);
    }

    public function testGivesUpAfterADay(): void
    {
        $this->changeStatus($this->order(), 'processing');
        $this->db()->update('bizway_messages_message', ['queued_at' => gmdate('Y-m-d H:i:s', time() - 90000), 'reason' => 'NO_ANSWER']);
        $this->send();
        $this->assertSame(['expired', 'NO_ANSWER'], $this->stateOf('processing'));
        $this->assertSame([], $this->requests);
    }

    public function testACopyOfTheStoreStaysSilent(): void
    {
        $this->set('connection/site', 'https://the-real-store.example/');
        $this->changeStatus($this->order(), 'processing');
        $this->send();
        $this->assertSame([], $this->requests);
        $this->assertSame(['waiting', null], $this->stateOf('processing'));
    }

    public function testInvalidPhoneFails(): void
    {
        $this->changeStatus($this->order(phone: '98765-4321'), 'processing');
        $this->send();
        $this->assertSame(['failed', 'INVALID_PHONE'], $this->stateOf('processing'));
    }

    public function testDeliveryStatus(): void
    {
        $order = $this->order();
        $this->changeStatus($order, 'processing');
        $this->answers->append(new Response(202, [], json_encode(['id' => self::ACCEPTED])));
        $this->send();

        $this->answers->append(new Response(200, [], json_encode([['id' => self::ACCEPTED, 'status' => 'delivered', 'errorCode' => null]])));
        $this->delivery()->update();
        $this->assertSame(['delivered', null], $this->stateOf('processing'));
        $this->assertSame('ids=' . self::ACCEPTED, $this->requests[1]['request']->getUri()->getQuery());

        $this->answers->append(new Response(200, [], json_encode([['id' => self::ACCEPTED, 'status' => 'failed', 'errorCode' => 'RECIPIENT_UNREACHABLE']])));
        $this->delivery()->update();
        $this->assertSame(['failed', 'RECIPIENT_UNREACHABLE'], $this->stateOf('processing'));
        $this->assertStringContainsString('not delivered', $this->lastNote($order));
    }

    public function testCleaning(): void
    {
        $order = $this->order();
        $this->changeStatus($order, 'processing');
        $this->db()->insert('bizway_messages_consent', ['quote_id' => 999999998, 'agreed_at' => '2020-01-01 00:00:00']);
        $this->db()->update('bizway_messages_consent', ['agreed_at' => '2020-01-01 00:00:00']);
        $this->messages()->clean(90);
        $this->assertCount(1, $this->rows());
        $this->assertTrue($this->consent()->has((int)$order->getQuoteId()), 'kept while the order exists');
        $this->assertFalse($this->consent()->has(999999998));

        $this->db()->update('bizway_messages_message', ['queued_at' => '2020-01-01 00:00:00']);
        $this->messages()->clean(90);
        $this->assertSame([], $this->rows());
    }

    private function order(bool $agreed = true, string $phone = '(11) 98765-4321'): Order
    {
        static $quoteId = 900000000;
        $quoteId++;
        if ($agreed) {
            $this->db()->insert('bizway_messages_consent', ['quote_id' => $quoteId]);
        }
        $address = [
            'firstname' => 'Ana', 'lastname' => 'Silva', 'street' => 'Rua A, 1', 'city' => 'Bauru', 'postcode' => '17010-000',
            'country_id' => 'BR', 'region' => 'SP', 'telephone' => $phone, 'email' => 'ana@example.com',
        ];
        /** @var Order $order */
        $order = $this->objects->create(Order::class);
        $order->setData([
            'store_id' => 1, 'quote_id' => $quoteId, 'state' => Order::STATE_NEW, 'status' => 'pending',
            'customer_firstname' => "Ana\n Maria", 'customer_lastname' => 'Silva', 'customer_email' => 'ana@example.com', 'customer_is_guest' => 1,
            'base_currency_code' => 'BRL', 'order_currency_code' => 'BRL', 'store_currency_code' => 'BRL', 'global_currency_code' => 'BRL',
            'grand_total' => 150, 'base_grand_total' => 150, 'store_to_order_rate' => 1, 'base_to_order_rate' => 1,
        ]);
        $order->setBillingAddress($this->objects->create(Address::class, ['data' => $address + ['address_type' => 'billing']]));
        $order->setShippingAddress($this->objects->create(Address::class, ['data' => $address + ['address_type' => 'shipping']]));
        $order->setPayment($this->objects->create(Payment::class)->setMethod('checkmo'));
        $order->save();
        return $order;
    }

    /** As another request would do it: load, change, save. */
    private function changeStatus(Order $order, string $status): void
    {
        $this->objects->create(Order::class)->load($order->getId())->setStatus($status)->save();
    }

    private function lastNote(Order $order): string
    {
        return (string)$this->db()->fetchOne(
            'SELECT comment FROM sales_order_status_history WHERE parent_id = ? ORDER BY entity_id DESC LIMIT 1',
            [$order->getId()]
        );
    }

    private function stateOf(string $status): array
    {
        return array_values($this->db()->fetchRow('SELECT state, reason FROM bizway_messages_message WHERE order_status = ?', [$status]) ?: []);
    }

    private function rows(): array
    {
        return $this->db()->fetchAll('SELECT * FROM bizway_messages_message ORDER BY message_id');
    }

    private function makeDue(): void
    {
        $this->db()->update('bizway_messages_message', ['next_attempt_at' => gmdate('Y-m-d H:i:s', time() - 1)]);
    }

    private function send(): void
    {
        $this->objects->create(Sender::class, ['api' => $this->api()])->run();
    }

    private function delivery(): DeliveryStatus
    {
        return $this->objects->create(DeliveryStatus::class, ['api' => $this->api()]);
    }

    private function api(): Client
    {
        $stack = HandlerStack::create($this->answers);
        $stack->push(Middleware::history($this->requests));
        $clients = $this->createStub(ClientFactory::class);
        $clients->method('create')->willReturn(new HttpClient(['handler' => $stack]));
        return $this->objects->create(Client::class, ['clients' => $clients]);
    }

    private function messages(): Message
    {
        return $this->objects->get(Message::class);
    }

    private function consent(): Consent
    {
        return $this->objects->get(Consent::class);
    }

    private function set(string $path, ?string $value): void
    {
        $this->objects->get(MutableScopeConfigInterface::class)->setValue('bizway_messages/' . $path, $value);
        $this->objects->get(MutableScopeConfigInterface::class)->setValue('bizway_messages/' . $path, $value, 'store', 1);
        $this->objects->get(MutableScopeConfigInterface::class)->setValue('bizway_messages/' . $path, $value, 'store');
    }

    private function db(): \Magento\Framework\DB\Adapter\AdapterInterface
    {
        return $this->objects->get(ResourceConnection::class)->getConnection('sales');
    }
}
