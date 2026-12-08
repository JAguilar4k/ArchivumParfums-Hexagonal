<?php

declare(strict_types=1);

return [
    'titles' => [
        'order_placed' => 'Recibimos tu pedido',
        'appointment_booked' => 'Reservamos tu cita de prueba',
        'appointment_reminder_first' => 'Recordatorio de tu cita de prueba',
        'appointment_reminder_second' => 'Tu cita de prueba se acerca',
        'waitlist_offer' => 'Hay un espacio para tu cita',
        'order_ready' => 'Tu pedido está listo',
        'payment_succeeded' => 'Confirmamos tu pago',
    ],
    'open_app' => 'Abrir ArchivumParfums',
    'order_placed' => 'Recibimos tu pedido :reference. Consulta su estado y el saldo en Mis pedidos.',
    'appointment_booked' => 'Reservamos tu cita de prueba para el :starts_at (hora de la tienda). Referencia: :reference. Consulta los detalles en Mis citas.',
    'appointment_reminder_first' => 'Te recordamos tu cita de :service el :starts_at (hora de la tienda). Lugar: :place. Perfumes a probar: :perfumes.',
    'appointment_reminder_second' => 'Tu cita de :service se acerca. Es el :starts_at (hora de la tienda). Lugar: :place. Perfumes a probar: :perfumes.',
    'perfumes_pending' => 'por elegir',
    'waitlist_offer' => 'Te apartamos un espacio para :service el :starts_at con :person. Lugar: :place. Acepta la oferta en tu lista de espera antes del :deadline (hora de la tienda).',
    'open_waitlist' => 'Abrir mi lista de espera',
    'place_pending' => 'por coordinar con la tienda',
    'service_unavailable' => 'tu cita de prueba',
    'person_unavailable' => 'el personal de la tienda',
    'order_ready' => 'Tu pedido :reference está listo. El saldo pendiente es de ₡:balance. Consulta los detalles en Mis pedidos.',
    'payment_succeeded' => 'Confirmamos el pago de :purpose de tu :payable_type por ₡:amount_crc.',
    'payment_succeeded_paypal' => 'Confirmamos el pago de :purpose de tu :payable_type por ₡:amount_crc. PayPal cobró US$:amount_usd.',
    'payment_purposes' => [
        'deposit' => 'depósito',
        'balance' => 'saldo',
        'full' => 'monto total',
    ],
    'payment_payables' => [
        'order' => 'pedido',
        'decant_pack' => 'paquete de decants',
    ],
];
