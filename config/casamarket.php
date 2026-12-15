<?php

return [
    // Permite el reinicio de datos desde Ajustes. Ponlo en false (ALLOW_SYSTEM_RESET=false en .env)
    // cuando el sistema ya emita comprobantes reales en producción.
    // Aunque esté en true, se bloquea para siempre cuando la empresa pasa a SUNAT producción.
    'allow_reset' => env('ALLOW_SYSTEM_RESET', false),

    // Descuento máximo (en % del total de la venta) que puede dar un cajero. Vacío = sin tope.
    // Encargados y administradores no tienen tope.
    'cashier_max_discount_percent' => env('CASHIER_MAX_DISCOUNT_PERCENT'),

    // Muestra «Entrada de producción» (negocios que fabrican lo que venden)
    'production_enabled' => env('PRODUCTION_ENABLED', false),

    // Colores por modelo y motos compatibles. Si no se indica, se activa junto con la producción
    'parts_catalog' => env('PARTS_CATALOG', env('PRODUCTION_ENABLED', false)),

    // Cotizaciones, pedidos con adelanto y cuentas por cobrar. Si no se indica, se activa junto con la producción
    'orders_enabled' => env('ORDERS_ENABLED', env('PRODUCTION_ENABLED', false)),

    // Condición que se imprime en cotizaciones y pedidos
    'order_terms' => env('ORDER_TERMS', 'Al confirmar el pedido, el cliente acepta que el adelanto no se devuelve si lo cancela.'),

    // true = la cola (envíos a SUNAT) la procesa el programador de tareas, sin un proceso aparte
    'queue_via_scheduler' => env('QUEUE_VIA_SCHEDULER', false),

    // Comprueba el certificado del servidor de SUNAT en cada envío. Déjalo en true: con false, alguien en la red
    // podría hacerse pasar por SUNAT y obtener la clave SOL.
    'sunat_verify_tls' => env('SUNAT_VERIFY_TLS', true),
];