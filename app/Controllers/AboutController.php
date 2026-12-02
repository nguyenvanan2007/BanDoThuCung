<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;

final class AboutController extends Controller
{
    public function show(): void
    {
        $this->render('pages/about', [
            'title' => 'Giới thiệu TPet | Cửa hàng dành cho chó và mèo',
            'description' => 'Tìm hiểu về TPet và định hướng giúp việc chọn thức ăn cho chó mèo trở nên dễ dàng, gần gũi hơn.',
        ]);
    }
}
