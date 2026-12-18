<?php

return [
    // Permite el reinicio de datos desde Ajustes. Ponlo en false (ALLOW_SYSTEM_RESET=false en .env)
    // cuando el sistema ya emita comprobantes reales en producción.
    // Aunque esté en true, se bloquea para siempre cuando la empresa pasa a SUNAT producción.
    'allow_reset' => env('ALLOW_SYSTEM_RESET', false),

    // Descuento máximo (en % del total de la venta) que puede dar un cajero. Vacío = sin tope.
    // Encargados y administradores no tienen tope.
    'cashier_max_discount_percent' => env('CASHIER_MAX_DISCOUNT_PERCENT'),

    // Muestra «Entrada al almacén» (negocios que fabrican lo que venden)
    'production_enabled' => env('PRODUCTION_ENABLED', false),

    // Colores por modelo y motos compatibles. Si no se indica, se activa junto con la producción
    'parts_catalog' => env('PARTS_CATALOG', env('PRODUCTION_ENABLED', false)),

    // Botones de partida del formulario rápido. En cuanto se guarda un producto con otro tipo, moto o color,
    // también aparece como botón. Se cambian en .env separados por comas (la moto como Marca|Modelo).
    'part_types' => array_filter(array_map('trim', explode(',', (string) env('PART_TYPES', 'Carenado completo,Máscara,Coleta,Guardafango,Tapas laterales,Accesorio')))),
    'moto_models' => array_filter(array_map('trim', explode(',', (string) env('MOTO_MODELS', 'Honda|Bross,Honda|CB110,Honda|CB160F,Honda|CRF250R,Yamaha|FZ16,Bajaj|Pulsar NS200,Bajaj|Pulsar 135,Bajaj|Pulsar 180')))),

    // Cotizaciones, pedidos con adelanto y cuentas por cobrar. Si no se indica, se activa junto con la producción
    'orders_enabled' => env('ORDERS_ENABLED', env('PRODUCTION_ENABLED', false)),

    // Lo que se pregunta siempre al recibir una moto: Nombre|cantidad, separados por comas
    'bike_checklist' => array_filter(array_map('trim', explode(',', (string) env('BIKE_CHECKLIST', 'Llaves|1,Espejos|2,Direccionales delanteras|2,Direccionales traseras|2,Faro delantero|1,Faro trasero|1,Placa|1,Parabrisas|1,Asiento|1,Tapas laterales|2,Guardafango delantero|1,Palancas de freno y embrague|2,Tapa del tanque|1,Batería|1,Herramientas|1,Tarjeta de propiedad|1')))),

    // Trabajos que se agregan a una pieza del pedido. Los que se escriban a mano también quedan como botón
    'order_extras' => array_filter(array_map('trim', explode(',', (string) env('ORDER_EXTRAS', 'Pintado,Stickers,Instalación,Envío')))),

    // Lo que agrega de un toque el botón «Servicio completo»
    'order_full_service' => array_filter(array_map('trim', explode(',', (string) env('ORDER_FULL_SERVICE', 'Pintado,Stickers,Instalación')))),

    // Carpeta con un diseño hecho a medida para esta empresa (page, head, clock, notes, ship-logo y ship-contact .jpg).
    // Vacío = cada empresa arma el suyo en Ajustes → Diseño del pedido, con su logo y sus colores
    'order_brand_path' => env('ORDER_BRAND_PATH'),

    // Condición que se imprime en cotizaciones y pedidos
    'order_terms' => env('ORDER_TERMS', 'Al confirmar el pedido, el cliente acepta que el adelanto no se devuelve si lo cancela.'),

    // Inicio con botones grandes, menú corto y pantalla de Cuentas. Si no se indica, se activa junto con la producción
    'simple_mode' => env('SIMPLE_MODE', env('PRODUCTION_ENABLED', false)),
    // La caja se abre sola con el primer cobro del día, con el efectivo que se dejó al cerrar
    'auto_open_cash' => env('AUTO_OPEN_CASH', env('SIMPLE_MODE', env('PRODUCTION_ENABLED', false))),
    // Una sola caja para toda la sucursal (varias personas, un solo cajón de dinero). En false, una por usuario
    'shared_cash' => env('SHARED_CASH', env('SIMPLE_MODE', env('PRODUCTION_ENABLED', false))),

    // true = la cola (envíos a SUNAT) la procesa el programador de tareas, sin un proceso aparte
    'queue_via_scheduler' => env('QUEUE_VIA_SCHEDULER', false),

    // Comprueba el certificado del servidor de SUNAT en cada envío. Déjalo en true: con false, alguien en la red
    // podría hacerse pasar por SUNAT y obtener la clave SOL.
    'sunat_verify_tls' => env('SUNAT_VERIFY_TLS', true),
];