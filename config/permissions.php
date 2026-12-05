<?php

/*
 * هەموو کلیلەکانی دەسەڵاتی سیستەم لێرەدایە.
 * seeder و Gate هەمووی لێرە دەخوێننەوە، بۆیە هەر ناوێک کە لە seeder دا بەکار دێت، دەبێت لێرە هەبێت.
 */
return [
    'groups' => [
        'users' => [
            'users.view' => 'بینینی کارمەندان',
            'users.create' => 'زیادکردنی کارمەند',
            'users.update' => 'دەستکاریکردنی کارمەند',
            'users.assign_role' => 'گۆڕینی ڕۆڵی کارمەند',
            'users.grant_permission' => 'دانانی دەسەڵاتی تاکەکەسی',
        ],
        'roles' => [
            'roles.manage' => 'بەڕێوەبردنی ڕۆڵ و دەسەڵات',
        ],
        'branches' => [
            'branches.manage' => 'بەڕێوەبردنی لقەکان',
        ],
        'audit' => [
            'audit.view' => 'بینینی تۆماری گۆڕانکاری',
            'backups.manage' => 'پاشەکەوت (Backup) و داگرتنی داتابەیس',
        ],
        'customers' => [
            'customers.view' => 'بینینی کڕیاران',
            'customers.create' => 'زیادکردنی کڕیار',
            'customers.update' => 'دەستکاریکردنی کڕیار',
            'customers.delete' => 'ئەرشیفکردنی کڕیار',
        ],
        'vehicles' => [
            'vehicles.view' => 'بینینی ئۆتۆمبێلەکان',
            'vehicles.create' => 'زیادکردنی ئۆتۆمبێل',
            'vehicles.update' => 'دەستکاریکردنی ئۆتۆمبێل',
            'vehicles.transfer' => 'گواستنەوەی خاوەندارێتی ئۆتۆمبێل',
            'vehicles.delete' => 'ئەرشیفکردنی ئۆتۆمبێل',
        ],
        'appointments' => [
            'appointments.view' => 'بینینی نۆرە و تابلۆی وۆرکشۆپ',
            'appointments.manage' => 'دانان، گۆڕین و سپاردنی نۆرە',
        ],
        'repair_requests' => [
            'repair_requests.view' => 'بینینی داواکارییەکانی چاککردنەوە (ئەپ)',
            'repair_requests.manage' => 'وەرگرتن و ناردنی وەستا بۆ داواکاری چاککردنەوە',
        ],
        'scheduling' => [
            'services.manage' => 'بەڕێوەبردنی خزمەتگوزاری و نرخ',
            'bays.manage' => 'بەڕێوەبردنی شوێنەکانی کار',
            'technicians.manage' => 'شارەزایی، شەفت و مۆڵەتی وەستاکان',
        ],
        'inspections' => [
            'inspections.view' => 'بینینی پشکنین و ڕاپۆرتی تەندروستی ئۆتۆمبێل',
            'inspections.perform' => 'ئەنجامدانی پشکنین (Checklist، وێنە، AI)',
            'inspections.send' => 'ناردنی ڕاپۆرتی پشکنین بۆ کڕیار',
        ],
        'estimates' => [
            'estimates.view' => 'بینینی خەمڵاندنی تێچوو',
            'estimates.manage' => 'نووسینی خەمڵاندن و ناردنی داوای پەسەندکردن',
        ],
        'workorders' => [
            'workorders.view' => 'بینینی فەرمانی کار و تابلۆی وۆرکشۆپ',
            'workorders.manage' => 'دروستکردنی فەرمانی کار، دابەشکردنی کار و ڕادەستکردنەوە',
            'jobs.work' => 'کارکردن لەسەر Job Card (▶️⏸️✅، پارچە، یاریدەدەری AI)',
            'qc.perform' => 'پشکنینی کوالیتی (QC) پێش ڕادەستکردنەوە',
        ],
        'inventory' => [
            'inventory.view' => 'بینینی کۆگا و پارچەکان',
            'inventory.manage' => 'وەرگرتن، ڕاستکردنەوە، شوێنی پارچە و OCR',
            'purchasing.manage' => 'فەرمانی کڕین و دابینکەران',
            'suppliers.pay' => 'پارەدان بە دابینکەران',
        ],
        'sales' => [
            'sales.view' => 'بینینی پسوولە و فرۆشتن',
            'sales.create' => 'فرۆشتن لە سندوق و دروستکردنی پسوولە',
            'sales.discount' => 'دانانی داشکاندن',
            'sales.void' => 'هەڵوەشاندنەوەی پسوولە',
            'sales.reports' => 'ڕاپۆرتی فرۆشتن، قازانج و قەرز',
        ],
        'payments' => [
            'payments.create' => 'زیادکردنی پارەدان',
        ],
        'pos' => [
            'pos.open_session' => 'کردنەوەی دانیشتنی کاشێر',
        ],
        'warranty' => [
            'warranty.view' => 'بینینی گەرەنتی و داواکارییەکانی گەرەنتی',
            'warranty.manage' => 'زیادکردنی گەرەنتی و بەڕێوەبردنی داواکاری (ناوخۆیی و کۆمپانیا)',
        ],
        'iot' => [
            'iot.view' => 'بینینی کۆدی کێشە (DTC) و بیرخستنەوەی چاککردنەوە',
            'iot.manage' => 'تۆمارکردنی کۆد و ناردنی بیرخستنەوە بۆ کڕیار',
            'iot.devices' => 'کلیلی ئامێرەکانی IoT / OBD-II',
            'equipment.manage' => 'بەڕێوەبردنی ئامێرەکانی وۆرکشۆپ (خزمەت و کالیبریشن)',
        ],
        'finance' => [
            'finance.view' => 'ڕاپۆرتی دارایی: قازانج و زەرەر، پارەی هاتوو و ڕۆیشتوو',
            'expenses.manage' => 'تۆمارکردنی خەرجییەکان',
            'commissions.manage' => 'حیسابکردن و دانی کۆمسیۆنی وەستاکان',
            'payroll.manage' => 'دانانی مووچە و دانی مووچەی مانگانەی کارمەندان',
        ],
    ],
];
