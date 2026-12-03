<?php
/**
 * @var array<string,int> $orderCounts
 * @var array<int,array<string,mixed>> $dailyRevenue
 * @var array<int,array<string,mixed>> $monthlyRevenue
 * @var array<int,array<string,mixed>> $bestSellers
 * @var array<int,array<string,mixed>> $slowSellers
 * @var array<int,array<string,mixed>> $inventoryAlerts
 * @var array<int,array<string,mixed>> $couponUsage
 */
$buildRevenueChart = static function (array $rows): array {
    $periodTotals = [];
    foreach ($rows as $row) {
        $period = (string) $row['period'];
        $periodTotals[$period] ??= ['paid' => 0, 'refunded' => 0];
        $amount = (int) $row['total_vnd'];
        if ($row['payment_status'] === 'paid') {
            $periodTotals[$period]['paid'] += max(0, $amount);
        } elseif ($row['payment_status'] === 'refunded') {
            $periodTotals[$period]['refunded'] += abs($amount);
        }
    }
    ksort($periodTotals);

    $chartRows = [];
    $grossTotal = 0;
    $refundTotal = 0;
    $netTotal = 0;
    $minimum = 0;
    $maximum = 0;
    foreach ($periodTotals as $period => $totals) {
        $net = $totals['paid'] - $totals['refunded'];
        $grossTotal += $totals['paid'];
        $refundTotal += $totals['refunded'];
        $netTotal += $net;
        $minimum = min($minimum, $net);
        $maximum = max($maximum, $totals['paid'], $net);
        $chartRows[] = [
            'period' => $period,
            'paid' => $totals['paid'],
            'refunded' => $totals['refunded'],
            'net' => $net,
        ];
    }
    if ($minimum === $maximum) {
        $maximum = $minimum + 1;
    }

    return [
        'rows' => $chartRows,
        'gross' => $grossTotal,
        'refunded' => $refundTotal,
        'net' => $netTotal,
        'minimum' => $minimum,
        'maximum' => $maximum,
    ];
};
$dailyChart = $buildRevenueChart($dailyRevenue);
$monthlyChart = $buildRevenueChart($monthlyRevenue);
$formatChartAmount = static function (int $amount): string {
    if (abs($amount) >= 1000000) {
        return number_format($amount / 1000000, 1, ',', '.') . ' tr';
    }

    if (abs($amount) >= 1000) {
        return number_format($amount / 1000, 0, ',', '.') . 'k';
    }

    return number_format($amount, 0, ',', '.') . ' ₫';
};
?>
<section class="page-heading admin-page-heading">
    <div>
        <p class="eyebrow"><a href="/admin">Quản trị</a> / Báo cáo</p>
        <h1>Báo cáo cửa hàng</h1>
        <p class="page-description">Doanh thu chỉ tính cho đơn đã hoàn tất sau khi khách xác nhận nhận hàng; khoản hoàn tiền được trừ vào doanh thu ròng.</p>
    </div>
</section>

<section class="admin-content-card">
    <h2>Biểu đồ doanh thu và tiền hoàn</h2>
    <p class="report-chart-note">Cột xanh là tiền đã thu, phần đỏ là tiền hoàn; đường xanh dương là doanh thu ròng. Báo cáo hiện chưa tính lợi nhuận vì chưa có dữ liệu giá vốn.</p>
    <div class="report-revenue-charts">
        <?php foreach ([
            ['title' => 'Theo tháng · 12 tháng gần nhất', 'chart' => $monthlyChart, 'daily' => false],
            ['title' => 'Theo ngày · 30 ngày gần nhất', 'chart' => $dailyChart, 'daily' => true],
        ] as $chartSection): ?>
            <section class="report-revenue-chart" aria-label="Doanh thu <?= e($chartSection['title']) ?>">
                <h3 class="report-chart-title"><?= e($chartSection['title']) ?></h3>
                <div class="report-chart-summary">
                    <span>Đã thu <strong><?= e(format_vnd($chartSection['chart']['gross'])) ?></strong></span>
                    <span>Hoàn <strong><?= e(format_vnd($chartSection['chart']['refunded'])) ?></strong></span>
                    <span>Ròng <strong><?= e(format_vnd($chartSection['chart']['net'])) ?></strong></span>
                </div>
                <?php if ($chartSection['chart']['rows'] === []): ?>
                    <p class="report-chart-empty">Chưa có doanh thu trong khoảng thời gian này.</p>
                <?php else: ?>
                    <?php
                    $chartWidth = 900;
                    $chartHeight = 340;
                    $plotLeft = 76;
                    $plotRight = 20;
                    $plotTop = 18;
                    $plotBottom = 54;
                    $plotWidth = $chartWidth - $plotLeft - $plotRight;
                    $plotHeight = $chartHeight - $plotTop - $plotBottom;
                    $valueRange = $chartSection['chart']['maximum'] - $chartSection['chart']['minimum'];
                    $valueY = static fn (int $value): float => $plotTop
                        + (($chartSection['chart']['maximum'] - $value) / $valueRange * $plotHeight);
                    $zeroY = $valueY(0);
                    $pointCount = count($chartSection['chart']['rows']);
                    $pointGap = $plotWidth / max(1, $pointCount);
                    $barWidth = min(24, $pointGap * 0.55);
                    $linePoints = [];
                    foreach ($chartSection['chart']['rows'] as $index => $row) {
                        $linePoints[] = number_format($plotLeft + ($index + 0.5) * $pointGap, 2, '.', '')
                            . ',' . number_format($valueY($row['net']), 2, '.', '');
                    }
                    ?>
                    <div class="report-chart-scroll">
                        <svg class="report-revenue-svg" viewBox="0 0 <?= $chartWidth ?> <?= $chartHeight ?>"
                             role="img" aria-label="Biểu đồ doanh thu <?= e($chartSection['title']) ?>">
                            <title>Doanh thu, tiền hoàn và doanh thu ròng <?= e($chartSection['title']) ?></title>
                            <?php for ($tick = 0; $tick <= 4; $tick++): ?>
                                <?php
                                $tickValue = (int) round(
                                    $chartSection['chart']['minimum'] + $valueRange * $tick / 4
                                );
                                $tickY = $valueY($tickValue);
                                ?>
                                <line class="report-chart-gridline" x1="<?= $plotLeft ?>" y1="<?= number_format($tickY, 2, '.', '') ?>"
                                      x2="<?= $chartWidth - $plotRight ?>" y2="<?= number_format($tickY, 2, '.', '') ?>" />
                                <text class="report-chart-axis-label" x="<?= $plotLeft - 8 ?>"
                                      y="<?= number_format($tickY + 4, 2, '.', '') ?>" text-anchor="end">
                                    <?= e($formatChartAmount($tickValue)) ?>
                                </text>
                            <?php endfor; ?>
                            <line class="report-chart-zero-line" x1="<?= $plotLeft ?>" y1="<?= number_format($zeroY, 2, '.', '') ?>"
                                  x2="<?= $chartWidth - $plotRight ?>" y2="<?= number_format($zeroY, 2, '.', '') ?>" />
                            <?php foreach ($chartSection['chart']['rows'] as $index => $row): ?>
                                <?php
                                $x = $plotLeft + ($index + 0.5) * $pointGap;
                                $paidY = $valueY($row['paid']);
                                $netY = $valueY($row['net']);
                                $refundY = min($paidY, $netY);
                                $refundHeight = abs($paidY - $netY);
                                $labelStep = max(1, (int) ceil($pointCount / 6));
                                $showLabel = $pointCount <= 12 || $index % $labelStep === 0 || $index === $pointCount - 1;
                                ?>
                                <g>
                                    <title><?= e($row['period']) ?> · Đã thu <?= e(format_vnd($row['paid'])) ?> · Hoàn <?= e(format_vnd($row['refunded'])) ?> · Ròng <?= e(format_vnd($row['net'])) ?></title>
                                    <rect class="report-chart-paid" x="<?= number_format($x - $barWidth / 2, 2, '.', '') ?>"
                                          y="<?= number_format(min($paidY, $zeroY), 2, '.', '') ?>"
                                          width="<?= number_format($barWidth, 2, '.', '') ?>"
                                          height="<?= number_format(max(1, abs($zeroY - $paidY)), 2, '.', '') ?>" />
                                    <?php if ($refundHeight > 0): ?>
                                        <rect class="report-chart-refund" x="<?= number_format($x - $barWidth / 2, 2, '.', '') ?>"
                                              y="<?= number_format($refundY, 2, '.', '') ?>"
                                              width="<?= number_format($barWidth, 2, '.', '') ?>"
                                              height="<?= number_format(max(1, $refundHeight), 2, '.', '') ?>" />
                                    <?php endif; ?>
                                    <?php if ($showLabel): ?>
                                        <text class="report-chart-axis-label" x="<?= number_format($x, 2, '.', '') ?>"
                                              y="<?= $chartHeight - 22 ?>" text-anchor="middle">
                                            <?= e(substr($row['period'], $chartSection['daily'] ? 5 : 2)) ?>
                                        </text>
                                    <?php endif; ?>
                                </g>
                            <?php endforeach; ?>
                            <polyline class="report-chart-net-line" points="<?= e(implode(' ', $linePoints)) ?>" />
                            <?php foreach ($chartSection['chart']['rows'] as $index => $row): ?>
                                <?php $x = $plotLeft + ($index + 0.5) * $pointGap; ?>
                                <circle class="report-chart-net-point" cx="<?= number_format($x, 2, '.', '') ?>"
                                        cy="<?= number_format($valueY($row['net']), 2, '.', '') ?>" r="3.5">
                                    <title><?= e($row['period']) ?> · Doanh thu ròng <?= e(format_vnd($row['net'])) ?></title>
                                </circle>
                            <?php endforeach; ?>
                        </svg>
                    </div>
                    <div class="report-chart-legend" aria-hidden="true">
                        <span><i class="report-legend-paid"></i>Tiền đã thu</span>
                        <span><i class="report-legend-refund"></i>Tiền hoàn</span>
                        <span><i class="report-legend-net"></i>Doanh thu ròng</span>
                    </div>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    </div>
</section>

<section class="admin-content-card">
    <h2>Đơn hàng theo trạng thái</h2>
    <div class="orders-table-wrap">
        <table class="orders-table admin-table">
            <thead><tr><th>Trạng thái</th><th>Số đơn</th></tr></thead>
            <tbody>
                <?php foreach ($orderCounts as $row): ?>
                    <tr>
                        <td>
                            <span class="order-status order-status-<?= e($row['status']) ?>">
                                <?= e(order_status_label((string) $row['status'])) ?>
                            </span>
                        </td>
                        <td><?= e($row['order_count']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="admin-content-card">
    <h2>Doanh thu theo ngày (30 ngày gần nhất)</h2>
    <div class="orders-table-wrap">
        <table class="orders-table admin-table">
            <thead><tr><th>Ngày</th><th>Thanh toán</th><th>Số đơn</th><th>Doanh thu ròng</th></tr></thead>
            <tbody>
                <?php foreach ($dailyRevenue as $row): ?>
                    <tr>
                        <td><?= e($row['period']) ?></td>
                        <td><?= e(payment_status_label((string) $row['payment_status'])) ?></td>
                        <td><?= e($row['order_count']) ?></td>
                        <td><?= e(format_vnd((int) $row['total_vnd'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="admin-content-card">
    <h2>Doanh thu theo tháng (12 tháng gần nhất)</h2>
    <div class="orders-table-wrap">
        <table class="orders-table admin-table">
            <thead><tr><th>Tháng</th><th>Thanh toán</th><th>Số đơn</th><th>Doanh thu ròng</th></tr></thead>
            <tbody>
                <?php foreach ($monthlyRevenue as $row): ?>
                    <tr>
                        <td><?= e($row['period']) ?></td>
                        <td><?= e(payment_status_label((string) $row['payment_status'])) ?></td>
                        <td><?= e($row['order_count']) ?></td>
                        <td><?= e(format_vnd((int) $row['total_vnd'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="admin-content-card">
    <h2>Sản phẩm bán chạy (30 ngày gần nhất)</h2>
    <div class="orders-table-wrap">
        <table class="orders-table admin-table">
            <thead><tr><th>Sản phẩm</th><th>SKU</th><th>Đã bán</th><th>Doanh số</th></tr></thead>
            <tbody>
                <?php foreach ($bestSellers as $row): ?>
                    <tr>
                        <td><?= e($row['product_name']) ?></td>
                        <td><?= e($row['product_sku']) ?></td>
                        <td><?= e($row['quantity_sold']) ?></td>
                        <td><?= e(format_vnd((int) $row['revenue_vnd'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="admin-content-card">
    <h2>Sản phẩm bán chậm (30 ngày gần nhất)</h2>
    <div class="orders-table-wrap">
        <table class="orders-table admin-table">
            <thead><tr><th>Sản phẩm</th><th>SKU</th><th>Đã bán</th></tr></thead>
            <tbody>
                <?php foreach ($slowSellers as $row): ?>
                    <tr>
                        <td><?= e($row['name']) ?></td>
                        <td><?= e($row['sku']) ?></td>
                        <td><?= e($row['quantity_sold']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="admin-content-card">
    <h2>Sắp hết hàng / hết hàng</h2>
    <div class="orders-table-wrap">
        <table class="orders-table admin-table">
            <thead><tr><th>Sản phẩm</th><th>SKU</th><th>Tồn kho</th><th>Ngưỡng cảnh báo</th></tr></thead>
            <tbody>
                <?php foreach ($inventoryAlerts as $row): ?>
                    <tr>
                        <td><?= e($row['name']) ?></td>
                        <td><?= e($row['sku']) ?></td>
                        <td><?= e($row['stock_quantity']) ?></td>
                        <td><?= e($row['low_stock_threshold']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="admin-content-card">
    <h2>Sử dụng mã giảm giá</h2>
    <div class="orders-table-wrap">
        <table class="orders-table admin-table">
            <thead><tr><th>Mã</th><th>Lượt dùng</th><th>Tổng giảm</th></tr></thead>
            <tbody>
                <?php foreach ($couponUsage as $row): ?>
                    <tr>
                        <td><?= e($row['coupon_code']) ?></td>
                        <td><?= e($row['usage_count']) ?></td>
                        <td><?= e(format_vnd((int) $row['discount_total_vnd'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
