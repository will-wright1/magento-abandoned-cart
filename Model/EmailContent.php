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

        foreach ($items as $item) {
            $name = $this->escaper->escapeHtml((string) $item['name']);
            $quantity = (float) $item['qty'];
            $rowTotal = $this->escaper->escapeHtml($formatPrice((float) $item['row_total']));
            $image = '';

            if (!empty($item['image_url'])) {
                $image = '<img src="' . $this->escaper->escapeUrl($item['image_url']) . '"'
                    . ' alt="' . $this->escaper->escapeHtmlAttr((string) $item['name']) . '"'
                    . ' width="64" height="64" style="display:block;object-fit:contain;" />';
            }

            $html .= '<tr>'
                . '<td style="width:64px;padding:12px 8px;border-bottom:1px solid #e5e7eb;">' . $image . '</td>'
                . '<td colspan="2" style="padding:12px 8px;border-bottom:1px solid #e5e7eb;">'
                . '<strong>' . $name . '</strong><br />'
                . $this->escaper->escapeHtml((string) __('Qty: %1', $quantity))
                . '</td>'
                . '<td style="padding:12px 8px;text-align:right;white-space:nowrap;border-bottom:1px solid #e5e7eb;">'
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
        return sprintf(
            '<tr style="font-weight:%s;">'
            . '<td colspan="3" style="padding:6px 8px;text-align:right;">%s</td>'
            . '<td style="padding:6px 8px;text-align:right;white-space:nowrap;">%s</td></tr>',
            $emphasis ? '700' : '400',
            $this->escaper->escapeHtml($label),
            $this->escaper->escapeHtml($value)
        );
    }
}
