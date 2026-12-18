# Bizway Mensagens for Magento 2

**Tell your customers about their orders on WhatsApp, where they already are.**

Your customers read WhatsApp in minutes; emails sit unopened. This free, open-source module sends a WhatsApp message each time an order changes status (payment confirmed, shipped with its tracking code, cancelled), through your [Bizway Mensagens](https://messages.bizway.com.br) account. Set it up once in the admin and it runs on its own.

![A message for each order status, filled from the order](docs/images/official-templates.png)

## Why Bizway Mensagens

[Bizway Mensagens](https://messages.bizway.com.br) is WhatsApp for businesses, made in Brazil:

- **Your WhatsApp numbers in one place**: official numbers of Meta's WhatsApp Business Platform, or a number connected by QR code.
- **One inbox for your team**: answers to your order messages arrive there, and anyone on the team can reply.
- **Approved templates, managed for you**: create them, send them for Meta's approval and follow their status in the same panel.
- **An API for everything else**: this module is built on it, and your own systems can use it too.

## What the module does

- **One message per order status.** You choose which statuses send something and what each one says.
- **Filled from the order:** the customer's name, order number, total, payment method, carrier and tracking number.
- **Official numbers** send approved templates; **numbers connected by QR code** send your own text.
- **Asks for the customer's agreement** in the checkout, as WhatsApp requires, and keeps it as proof.
- **Never sends the same message twice**, and keeps trying for 24 hours if our service can't be reached.
- **Every message in one list**, under **Sales > WhatsApp Messages**, with its delivery status and, when one fails, the reason in plain words.
- In **English, Portuguese, Spanish, Italian and German**.

| | |
|---|---|
| ![The checkout box](docs/images/checkout.png) | ![Every message and its status](docs/images/messages.png) |
| The customer agrees in the checkout. | Every message, its status and what went wrong. |

Supports Magento Open Source and Adobe Commerce **2.4.7, 2.4.8 and 2.4.9**, with the PHP versions each of them supports.

## Install

```bash
composer require grupo-biz/bizway-messages-magento
bin/magento module:enable Bizway_Messages
bin/magento setup:upgrade
bin/magento setup:di:compile        # production mode only
bin/magento setup:static-content:deploy   # production mode only
bin/magento cache:flush
```

Magento's cron must be running: messages are sent by a job that runs every minute.

## Set up

1. In Bizway Mensagens, go to **Developer** and create an API key with the permissions `messages:send`, `messages:read` and `sessions:read`.
2. In Magento, open **Stores > Configuration > Sales > Bizway Mensagens**.
3. Paste the key, click **Load numbers** and choose the number that sends the messages.
4. Under **Messages by Order Status**, add one message for each status that should send one:
   - **Official number:** pick an approved template and choose what fills each of its variables.
   - **Number connected by QR code:** write the text. The buttons below the text add values such as `{first_name}` or `{tracking}`.
5. Set **Send WhatsApp Messages** to **Yes** and save.

![Connection settings](docs/images/connection.png)

With a number connected by QR code, each status gets a text instead, and the buttons add the order's values:

![A text for each order status](docs/images/qr-code-text.png)

The key can be different per website, and the number and messages per store view, so a store with two brands can send from two numbers, each in its own language.

### Values a message can use

| Value | Example |
|---|---|
| `first_name` | Ana |
| `name` | Ana Silva |
| `order` | 000000106 |
| `total` | R$ 49,90 |
| `status` | Processing (the label your customers see) |
| `payment` | Pix |
| `carrier` | Correios (the title of the latest tracking number) |
| `tracking` | AA123456789BR (the latest tracking number added to the order) |
| `store` | The store name from **General > Store Information** |

An empty value goes out as `-` in a template, since WhatsApp refuses empty template values.

### Ready-to-use templates

Templates for official numbers are created and approved in Bizway Mensagens, under **Templates**. Use the **Utility** category. Some texts that get approved easily:

| Status | Portuguese (pt_BR) | English (en_US) | Spanish (es) |
|---|---|---|---|
| Paid | Oi, {{1}}! Recebemos o pagamento do pedido {{2}}. Avisaremos quando ele for enviado. | Hi {{1}}, we received the payment for order {{2}}. We'll let you know when it ships. | Hola, {{1}}. Recibimos el pago del pedido {{2}}. Te avisaremos cuando sea enviado. |
| Shipped | Seu pedido {{1}} foi enviado por {{2}}. Código de rastreio: {{3}}. | Your order {{1}} was shipped with {{2}}. Tracking number: {{3}}. | Tu pedido {{1}} fue enviado por {{2}}. Código de seguimiento: {{3}}. |
| Cancelled | O pedido {{1}} foi cancelado. Se tiver dúvidas, responda esta mensagem. | Order {{1}} was cancelled. If you have questions, reply to this message. | El pedido {{1}} fue cancelado. Si tienes dudas, responde este mensaje. |

## The customer's agreement

WhatsApp requires that customers agree to receive messages from your business, by its name. The module offers two ways, under **Customer Agreement**:

- **Box in the checkout (recommended):** a box above the **Place Order** button says *"I want updates about this order from {store name} on WhatsApp."* Only orders whose customer ticked it get messages. Orders without it are listed as **Not sent** with the reason.
- **They already agree elsewhere:** no box. Use it only when your terms, a sign-up form or another tool already record the agreement. Every order gets messages.

The agreement is kept in Magento only, with the exact wording the customer saw and the time. It stays with the order as proof; agreements of carts that never became an order are deleted after 90 days.

### Other checkouts

The box is built for Magento's own checkout (Luma and themes based on it). A different checkout (Hyvä Checkout, one-step checkouts, a headless storefront) can save the agreement through these REST calls, sent when the customer ticks or unticks the box:

```http
PUT /rest/V1/bizway-messages/guest-carts/{maskedCartId}/consent
PUT /rest/V1/bizway-messages/carts/mine/consent      (with the customer's token)
Content-Type: application/json

{"agreed": true}
```

They answer `true`. `{"agreed": false}` removes the agreement.

## What happens to a message

| State | Meaning |
|---|---|
| Waiting | In the queue. The cron job sends it within a minute. |
| Being sent | Bizway Mensagens accepted it. |
| Sent, Delivered, Read | As WhatsApp reports. Checked every 5 minutes for a day. |
| Failed | Refused, for example an invalid phone or a template no longer approved. The reason is shown. |
| Given up | Our service could not be reached for 24 hours. |
| Not sent | No agreement, or no valid phone. Nothing was sent. |

**Failed** and **Given up** messages can be sent again from the grid: select them and choose **Send again**. A note is added to the order's history when a message is sent or fails.

The phone comes from the billing address (or the field chosen in **Phone Comes From**). Brazilian numbers can be typed with or without the area code `55`; other countries use the address's country to complete the number.

## Good to know

- **Copies of the store don't send.** The key belongs to the address where it was saved. A copy of the database on a staging server keeps the key but sends nothing, and the admin shows why. Save the key again on that server if it should send.
- **QR code numbers can be blocked by WhatsApp.** WhatsApp does not allow automated messages from numbers connected by QR code. Prefer an official number for order messages.
- **Your API key** is stored encrypted. It can also be set in `app/etc/env.php` or in the `CONFIG__DEFAULT__BIZWAY_MESSAGES__CONNECTION__API_KEY` environment variable.
- **Logs** go to `var/log/bizway_messages.log`. Phones are masked in logs and in the grid.
- Sent messages and their history are deleted after 90 days.

## Develop

`dev/` holds a complete Magento in Docker, with a simulated Bizway Mensagens API so nothing real is sent.

```bash
dev/setup.sh 2.4.9      # http://localhost:4780, admin / Admin123456
dev/setup.sh 2.4.7      # http://localhost:4781
dev/test.sh 2.4.9       # unit and integration tests
```

The simulated API accepts any key starting with `wsk_`. To try a real account, start the store with `API_URL=https://api-stg.messages.bizway.com.br`.

## License

MIT. See [LICENSE](LICENSE).
