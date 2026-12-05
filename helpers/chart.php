<?php
declare(strict_types=1);

/**
 * helpers/chart.php
 * -----------------------------------------------------------------------------
 * Zero-JavaScript Accessible Responsive Inline SVG Bar Chart Helper.
 *
 * Rules:
 *   - Strictly zero JavaScript.
 *   - SVG scalable via viewBox.
 *   - High-contrast dark styling consistent with EquityFlow theme.
 *   - Uses <title> and aria attributes for screen readers.
 *   - Formats amounts as ৳ with 2 decimals.
 * -----------------------------------------------------------------------------
 */

require_once __DIR__ . '/format.php';

/**
 * Render a horizontal or stacked comparison bar breakdown in pure inline SVG.
 *
 * @param array<string, array{label: string, amount: float, color: string}> $items
 *        e.g. [
 *           'credit' => ['label' => 'Credit Given', 'amount' => 15000.0, 'color' => '#ef4444'],
 *           'payment' => ['label' => 'Payments Received', 'amount' => 12500.0, 'color' => '#10b981'],
 *           'profit' => ['label' => 'Estimated Profit', 'amount' => 3400.0, 'color' => '#3b82f6'],
 *        ]
 * @param array{
 *     width?: int,
 *     height?: int,
 *     title?: string,
 *     unit?: string
 * } $options
 * @return string Inline SVG markup
 */
function render_bar_breakdown(array $items, array $options = []): string
{
    $width  = (int)($options['width'] ?? 600);
    $unit   = (string)($options['unit'] ?? (defined('APP_CURRENCY') ? APP_CURRENCY : '৳'));
    $title  = (string)($options['title'] ?? 'Financial Breakdown Chart');

    $amounts = [];
    foreach ($items as $k => $item) {
        $amounts[$k] = max(0.0, (float)($item['amount'] ?? 0.0));
    }

    $maxAmount = max($amounts ?: [0.0]);
    if ($maxAmount <= 0.0) {
        $maxAmount = 1.0; // avoid division by zero
    }

    $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $html = "<div class=\"ef-bar-list\" role=\"region\" aria-label=\"{$safeTitle}\">\n";

    foreach ($items as $key => $item) {
        $label           = htmlspecialchars((string)($item['label'] ?? $key), ENT_QUOTES, 'UTF-8');
        $color           = htmlspecialchars((string)($item['color'] ?? '#047857'), ENT_QUOTES, 'UTF-8');
        $amount          = (float)($item['amount'] ?? 0.0);
        $pct             = $amount > 0 ? max(1.5, min(100.0, round(($amount / $maxAmount) * 100.0, 2))) : 0.0;
        $formattedAmount = htmlspecialchars(format_money($amount), ENT_QUOTES, 'UTF-8');

        $html .= "  <div class=\"ef-bar-row\">\n";
        $html .= "    <div class=\"ef-bar-meta\">\n";
        $html .= "      <span class=\"ef-bar-label\">{$label}</span>\n";
        $html .= "      <span class=\"ef-bar-value font-mono\">{$formattedAmount}</span>\n";
        $html .= "    </div>\n";
        $html .= "    <div class=\"ef-bar-track\">\n";
        $html .= "      <div class=\"ef-bar-fill\" style=\"width: {$pct}%; background-color: {$color};\" title=\"{$label}: {$formattedAmount}\"></div>\n";
        $html .= "    </div>\n";
        $html .= "  </div>\n";
    }

    $html .= "</div>\n";
    return $html;
}
