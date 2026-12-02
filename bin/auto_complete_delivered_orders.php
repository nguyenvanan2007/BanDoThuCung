<?php

declare(strict_types=1);

use App\Core\Database;
use App\Models\Admin\AdminOrderManager;

$projectRoot = dirname(__DIR__);
require $projectRoot . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

Dotenv\Dotenv::createImmutable($projectRoot)->safeLoad();

$completedCount = (new AdminOrderManager(Database::connection()))->autoCompleteDeliveredOrders();

printf("Tự động hoàn tất %d đơn hàng đã giao.\n", $completedCount);
