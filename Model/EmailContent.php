<?php
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Model;

use Magento\Framework\Escaper;
use Magento\Store\Model\Store;
use NumberFormatter;

class EmailContent
{
    public function __construct(
        private readonly Config $config,
        private readonly CartItemsRegistry $cartItemsRegistry,
        private readonly Escaper $escaper
    ) {
    }

    /**
     * @param array<string, mixed> $cart Quote amounts, currency and customer details
     * @param array<int, array<string, mixed>> $items Visible quote items with optional image URLs
     * @return array<string, mixed>
     */
    public function getTemplateVars(
        Store $store,
        array $cart,
        array $items,
        int $stage,
        string $token,
        ?string $unsubscribeToken = null
    ): array {
        $storeId = (int) $store->getId();
        $customerName = trim(($cart['customer_firstname'] ?? '') . ' ' . ($cart['customer_lastname'] ?? ''));
        $storeName = $store->getConfig('general/store_information/name') ?: $store->getFrontendName();
        $currency = ($cart['quote_currency_code'] ?? '') ?: $store->getDefaultCurrencyCode();
        $formatter = new NumberFormatter((string) $store->getConfig('general/locale/code'), NumberFormatter::CURRENCY);
        $formatPrice = static fn (float $amount): string => $formatter->formatCurrency($amount, $currency)
            ?: sprintf('%s %.2f', $currency, $amount);

        $urlOptions = ['_nosid' => true, '_secure' => $store->isFrontUrlSecure()];
        $restoreUrl = $store->getUrl('abandonedcart/cart/restore', $urlOptions + ['_query' => [
            'token' => $token,
            'utm_source' => 'email',
            'utm_medium' => 'abandoned_cart',
            'utm_campaign' => 'stage_' . $stage,
            'utm_content' => 'cta_button',
        ]]);
        $unsubscribeUrl = $store->getUrl('abandonedcart/cart/unsubscribe', $urlOptions + [
            '_query' => ['token' => $unsubscribeToken ?? $token],
        ]);

        $this->cartItemsRegistry->setHtml(
            $this->renderCartItems($items, $formatPrice) . $this->renderTotals($cart, $formatPrice)
        );

        return [
            'customer_name' => $customerName !== '' ? $customerName : (string) __('there'),
            'customer_email' => $cart['customer_email'],
            'cart_items_html' => CartItemsRegistry::PLACEHOLDER,
            'cart_subtotal' => (float) $cart['grand_total'],
            'cart_subtotal_formatted' => $formatPrice((float) $cart['grand_total']),
            'restore_url' => $restoreUrl,
            'unsubscribe_url' => $unsubscribeUrl,
            'store_name' => $storeName,
            'store_phone' => (string) $store->getConfig('general/store_information/phone'),
            'subject' => (string) match ($stage) {
                2 => __('Still thinking it over?'),
                3 => __('A final reminder about your cart'),
                default => __('You left something in your cart'),
            },
            'email_stage' => $stage,
            'free_delivery_enabled' => $this->config->isFreeDeliveryEnabled($storeId),
        ];
    }

    private function renderCartItems(array $items, callable $formatPrice): string
    {
        $html = '';
        $cellStyle = 'padding:10px 8px;border-bottom:1px solid #dde3ea;'
            . 'vertical-align:top;font-size:14px;line-height:1.4;';

        foreach ($items as $item) {
            $name = $this->escaper->escapeHtml((string) $item['name']);
            $quantity = (float) $item['qty'];
            $rowTotal = $this->escaper->escapeHtml($formatPrice((float) $item['row_total']));
            $product = $name;

            if (!empty($item['image_url'])) {
                $product = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>'
                    . '<td width="36" style="width:36px;padding:0 6px 0 0;vertical-align:top;">'
                    . '<img src="' . $this->escaper->escapeUrl($item['image_url']) . '"'
                    . ' alt="" width="36" height="36" style="display:block;border:0;" />'
                    . '</td><td style="padding:0;vertical-align:top;word-break:break-word;overflow-wrap:anywhere;">'
                    . $name . '</td></tr></table>';
            }

            $html .= '<tr>'
                . '<th scope="row" colspan="2" align="left" style="' . $cellStyle
                . 'text-align:left;color:#17212f;font-weight:600;word-break:break-word;overflow-wrap:anywhere;">'
                . $product . '</th>'
                . '<td align="center" style="' . $cellStyle . 'text-align:center;white-space:nowrap;">'
                . $this->escaper->escapeHtml((string) $quantity)
                . '</td>'
                . '<td align="right" style="' . $cellStyle . 'text-align:right;white-space:nowrap;">'
                . $rowTotal . '</td></tr>';
        }

        return $html;
    }

    private function renderTotals(array $cart, callable $formatPrice): string
    {
        $subtotal = (float) ($cart['subtotal'] ?? 0);
        $html = $this->renderTotalRow((string) __('Items subtotal'), $formatPrice($subtotal));

        $discount = abs((float) ($cart['discount_amount'] ?? 0));
        if ($discount > 0.001) {
            $coupon = trim((string) ($cart['coupon_code'] ?? ''));
            $label = $coupon !== '' ? __('Discount (%1)', $coupon) : __('Discount');
            $html .= $this->renderTotalRow((string) $label, $formatPrice(-$discount));
        }

        $shippingMethod = trim((string) ($cart['shipping_method'] ?? ''));
        if ($shippingMethod !== '') {
            $shipping = (float) ($cart['shipping_amount'] ?? 0);
            $html .= $this->renderTotalRow(
                (string) __('Shipping'),
                $shipping > 0.001 ? $formatPrice($shipping) : (string) __('Free')
            );
        } elseif (empty($cart['is_virtual'])) {
            $html .= $this->renderTotalRow((string) __('Shipping'), (string) __('Calculated at checkout'));
        }

        $tax = (float) ($cart['tax_amount'] ?? 0);
        if ($tax > 0.001) {
            $html .= $this->renderTotalRow((string) __('Tax'), $formatPrice($tax));
        }

        return $html . $this->renderTotalRow((string) __('Cart total'), $formatPrice((float) $cart['grand_total']), true);
    }

    private function renderTotalRow(string $label, string $value, bool $emphasis = false): string
    {
        $cellStyle = 'padding:7px 8px;text-align:right;vertical-align:top;line-height:1.4;'
            . ($emphasis
                ? 'font-size:15px;font-weight:700;color:#17212f;background-color:#eaf0f5;border-top:1px solid #dde3ea;'
                : 'font-size:14px;font-weight:400;color:#344050;background-color:#f6f8fa;');

        return sprintf(
            '<tr><th scope="row" colspan="3" align="right" style="%1$s">%2$s</th>'
            . '<td align="right" style="%1$s">%3$s</td></tr>',
            $cellStyle,
            $this->escaper->escapeHtml($label),
            $this->escaper->escapeHtml($value)
        );
    }
}
