<?php

declare(strict_types=1);

return [
    'list_title' => 'Orders List',
    'list_subtitle' => 'Track and manage client orders',
    'create_title' => 'Create New Order',
    'create_subtitle' => 'Create order from camera vehicle or manually',
    'new_order' => 'New Order',
    'open_new_order' => 'Open New Order',
    'search_placeholder' => 'By plate number (e.g. 01A777AA)...',
    'date_from' => 'Start date',
    'date_to' => 'End date',

    // Form steps
    'step_1_plate_input' => '1. Plate Number Input Method',
    'select_from_camera' => 'Select from Camera',
    'manual_entry' => 'Enter Manually',
    'step_2_details' => '2. Order Details',
    'car_number' => 'License Plate Number',
    'car_number_label' => 'Vehicle License Plate',
    'car_number_placeholder' => '01A777AA',
    'plate_hint' => 'Enter uppercase letters (e.g. 01A777AA or 01777AAA)',
    'service_type' => 'Service Type',
    'select_service' => 'Select service type',
    'washer_worker' => 'Washer Staff',
    'select_washer' => 'Select washer',
    'no_washers' => 'You have no washers',
    'order_price' => 'Order Total',
    'calculated_price_info' => 'Price is calculated automatically based on selected service',
    'comments' => 'Notes (optional)',
    'comments_placeholder' => 'Client preferences or special vehicle notes...',
    'save_order' => 'Create Order',
    'submitting' => 'Creating...',

    // Actions & Table
    'start_washing' => 'Start',
    'finish_washing' => 'Finish',
    'cancel_order' => 'Cancel',
    'started_at' => 'Start Time',
    'finished_at' => 'Finish Time',
    'empty_orders' => 'No orders found',
    'operator' => 'Operator',
    'washer' => 'Washer',
    'branch' => 'Branch',
    'camera_select_hint' => 'Cars seen by the camera today without an order:',
    'no_recent_camera_cars' => 'No new cars from camera. You can enter the license plate manually.',
    'plate_has_unstarted_order' => 'Order #:id is already open for this car (:plate) but work has not started. Start or cancel that order first.',
    'plate_has_active_order' => 'This car (:plate) already has an active order #:id.',
];
