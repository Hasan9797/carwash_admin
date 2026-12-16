<?php

declare(strict_types=1);

return [
    'list_title' => 'Список заказов',
    'list_subtitle' => 'Отслеживание и управление заказами клиентов',
    'create_title' => 'Создать новый заказ',
    'create_subtitle' => 'Оформление заказа на авто с камеры или вручную',
    'new_order' => 'Новый заказ',
    'open_new_order' => 'Создать новый заказ',
    'search_placeholder' => 'По номеру (например 01A777AA)...',
    'date_from' => 'Дата начала',
    'date_to' => 'Дата окончания',

    // Form steps
    'step_1_plate_input' => '1. Способ ввода номера авто',
    'select_from_camera' => 'Выбрать с камеры',
    'manual_entry' => 'Ввести вручную',
    'step_2_details' => '2. Детали заказа',
    'car_number' => 'Номер автомобиля',
    'car_number_label' => 'Гос. номер автомобиля',
    'car_number_placeholder' => '01A777AA',
    'plate_hint' => 'Введите гос. номер заглавными буквами (например: 01A777AA или 01777AAA)',
    'service_type' => 'Вид услуги',
    'select_service' => 'Выберите вид услуги',
    'washer_worker' => 'Мойщик',
    'select_washer' => 'Выберите мойщика',
    'no_washers' => 'У вас нет сотрудников',
    'order_price' => 'Стоимость заказа',
    'calculated_price_info' => 'Цена рассчитывается автоматически по выбранной услуге',
    'comments' => 'Примечание (необязательно)',
    'comments_placeholder' => 'Пожелания клиента или особенности авто...',
    'save_order' => 'Создать заказ',
    'submitting' => 'Создание...',

    // Actions & Table
    'start_washing' => 'Начать',
    'finish_washing' => 'Завершить',
    'cancel_order' => 'Отменить',
    'started_at' => 'Время начала',
    'finished_at' => 'Время окончания',
    'empty_orders' => 'Заказы не найдены',
    'operator' => 'Оператор',
    'washer' => 'Мойщик',
    'branch' => 'Филиал',
    'camera_select_hint' => 'Автомобили, замеченные камерой сегодня и ещё без заказа:',
    'no_recent_camera_cars' => 'Новых авто с камеры нет. Вы можете ввести номер вручную.',
    'plate_has_unstarted_order' => 'Для машины (:plate) уже открыт заказ #:id, но работа не начата. Сначала начните или отмените этот заказ.',
    'plate_has_active_order' => 'Для автомобиля (:plate) уже есть активный заказ #:id.',
];
