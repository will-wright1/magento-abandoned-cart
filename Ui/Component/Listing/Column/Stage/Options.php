<?php
/**
 * Email stage options for admin grid filter
 */
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Ui\Component\Listing\Column\Stage;

use Magento\Framework\Data\OptionSourceInterface;

class Options implements OptionSourceInterface
{
    /**
     * @return array<int, array<string, string>>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => '1', 'label' => __('Stage 1 — Reminder')],
            ['value' => '2', 'label' => __('Stage 2 — Social Proof')],
            ['value' => '3', 'label' => __('Stage 3 — Last Chance / Trade')],
        ];
    }
}
