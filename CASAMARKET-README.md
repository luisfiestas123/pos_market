# CaserIA: notas de desarrollo

Sistema de punto de venta para bodegas y minimarkets (Perú): Laravel 11/12 + MySQL, arquitectura MVC con capa de servicios,
ventas con ticket/boleta/factura electrónica (SUNAT vía Greenter), caja, inventario, reportes y asistente de IA con voz.

## Instalación desde cero (automática)
Requisitos: **PHP 8.2+** (extensiones `mbstring openssl pdo_mysql soap zip dom xml curl fileinfo tokenizer`), **Composer**,
**Node 18+** y **MySQL/MariaDB** encendido. En Windows lo más simple es **Laragon** (trae todo) + Git Bash.
```bash
cd casamarket-pos                 # esta carpeta
./install.sh ~/proyectos/casamarket          # o: DB_PASS=miclave DB_USER=root ./install.sh C:/laragon/www/casamarket
```
El script: crea las bases de datos (`casamarket` y `casamarket_test`), instala Laravel + Breeze + Greenter + DomPDF + QR,
copia este código, configura el `.env` (MySQL, español, zona horaria **America/Lima**), registra el middleware de roles,
**desactiva el registro público**, genera un certificado de prueba para SUNAT beta, migra y carga datos iniciales,
compila los estilos y ejecuta las pruebas.
Al terminar: `php artisan serve` + `php artisan queue:work` (en otra terminal). Acceso inicial `admin@example.com` / `password`
(**cámbiala de inmediato**).

> Si algo falla, copia el mensaje completo del instalador o de `php artisan test` y envíamelo para corregirlo.

Instalación manual (alternativa): sigue los pasos del script `install.sh`, que está comentado paso a paso.

## Estructura de capas (siguientes fases)
- `Http/Controllers` delgados + `Http/Requests` (validación)
- `Services/` lógica de negocio: SaleService, InventoryService, CashService, SunatService
- `Models/` Eloquent + enums tipados en `Enums/`

## Decisiones de diseño
- `sale_items` guarda snapshot (descripción, precios) para que el comprobante no cambie.
- Correlativos con `lockForUpdate()` dentro de transacción (sin duplicados).
- Kardex en `inventory_movements`; stock actual en `product_stocks` por sucursal.
- Credenciales SOL y certificado se guardan cifrados (cast `encrypted`).
- Montos en DECIMAL, nunca float.

## Roadmap
1. ✅ Estructura, migraciones, modelos
2. ✅ Auth + roles, CRUD productos/clientes/proveedores, compras e inventario
3. ✅ Ventas (POS), caja, ticket/boleta/factura PDF, SunatService con Greenter
4. ✅ Configuración de empresa/certificado, series, usuarios, anulaciones ante SUNAT, reportes y dashboard
5. ✅ Asistente de negocio con IA y voz (en Reportes)
6. Notas de crédito/débito, ventas a crédito, descuentos, multi-sucursal completo

## Fase 2: puesta en marcha
```bash
composer require laravel/breeze --dev
php artisan breeze:install blade      # login, perfil, layout (Tailwind + Alpine)
# Copia este paquete encima (acepta reemplazar routes/web.php)
npm install && npm run build
```
Registra el middleware de rol en `bootstrap/app.php`:
```php
->withMiddleware(function (Middleware $middleware) {
    $middleware->alias(['role' => \App\Http\Middleware\EnsureUserHasRole::class]);
})
```
Desactiva el registro público (el admin crea los usuarios): elimina las rutas `register` de `routes/auth.php`.

### Qué incluye
- Roles: `admin`/`manager` (catálogo, compras, inventario) y `cashier` (clientes y, luego, ventas).
- `InventoryService`: único punto para mover stock (bloqueo, sin negativos, kardex).
- `PurchaseService`: compra → ingreso de stock → actualiza último costo; anulación revierte stock.
- CRUD con Form Requests: productos, categorías, clientes (valida DNI 8 / RUC 11 dígitos), proveedores.
- Vistas Blade: listados, formularios, compra con filas dinámicas (Alpine), inventario, kardex y ajustes.

## Fase 3: POS, caja, comprobantes y SUNAT

### Puesta en marcha
```bash
composer require greenter/lite barryvdh/laravel-dompdf simplesoftwareio/simple-qrcode
# PHP necesita: ext-soap, ext-zip, ext-openssl, ext-dom, ext-mbstring
php artisan migrate
php artisan queue:work            # procesa los envíos a SUNAT (QUEUE_CONNECTION=database)
php artisan schedule:work         # en producción: cron `* * * * * php artisan schedule:run`
```
El scheduler ejecuta `sunat:send-pending` cada 10 min para reintentar comprobantes pendientes o con error.

### Certificado y credenciales SOL
Las credenciales viven en la tabla `companies` (cifradas) y el certificado en `storage/app/private/`.
Para **beta** (RUC 20000000001, usuario `MODDATOS`, clave `moddatos`) basta un certificado de prueba:
```bash
mkdir -p storage/app/private/certs && cd storage/app/private/certs
openssl req -x509 -newkey rsa:2048 -nodes -days 365 -subj "/CN=BETA" -keyout key.pem -out cert.pem
cat key.pem cert.pem > beta.pem
```
Luego guarda `certificate_path = certs/beta.pem` en la empresa (por ejemplo en el seeder o con tinker).
Para **producción**: sube tu certificado digital (.pfx/.p12 con contraseña o .pem), usa tu RUC y un usuario SOL
secundario con permiso de facturación electrónica, y cambia `sunat_env` a `production`.
Si el .pfx es antiguo y OpenSSL 3 no lo lee, conviértelo con `openssl pkcs12 -legacy`.

### Flujo de una venta
1. El cajero abre caja (`/cash`) y vende en `/pos` (escáner o búsqueda; ticket, boleta o factura).
2. `SaleService` calcula IGV con los precios de la BD, valida reglas (factura = RUC, boleta ≥ S/ 700 = identificar),
   toma el correlativo con bloqueo, descuenta stock y registra pagos (el vuelto se descuenta del efectivo).
3. Boleta/factura: se encola `SendSaleToSunat` → `SunatService` genera y firma el XML UBL 2.1, lo envía, guarda XML y CDR
   y actualiza el estado (`accepted` / `rejected` / `error`). Los errores de conexión se reintentan con backoff.
4. Se abre el PDF (A4 con QR, o ticket de 80 mm). Los tickets internos no van a SUNAT.

### Pendiente / limitaciones conocidas
- Solo ventas al contado en soles, sin descuentos ni notas de crédito/débito todavía.
- Revisa los parámetros de tu cuenta SOL y consulta la documentación de Greenter/SUNAT antes de pasar a producción.

## Fase 4: administración, anulaciones SUNAT y reportes

### Puesta en marcha
```bash
php artisan migrate               # agrega sunat_void_requests
php artisan queue:work            # ahora también procesa las anulaciones
```
El menú (`resources/views/layouts/navigation.blade.php`) reemplaza al de Breeze y muestra grupos desplegables según el rol.

### Qué incluye
- **Empresa y SUNAT** (`/settings/company`, solo admin): datos del emisor, ambiente beta/producción, usuario y clave SOL
  (cifrada, nunca se muestra) y carga del certificado. Al subirlo se valida (contraseña, clave privada) y se muestra
  su fecha de vencimiento. Pasar a producción exige certificado y credenciales SOL.
- **Series** (`/settings/series`): crear series (B###, F###, T###), una activa por tipo, con último número configurable
  para continuar la numeración de otro sistema.
- **Usuarios** (`/users`): alta, rol (admin/encargado/cajero), sucursal y activación; no puedes desactivarte a ti mismo.
- **Anulación ante SUNAT**: si el comprobante ya fue aceptado, "Anular venta" crea una solicitud:
  factura → *comunicación de baja* (RA), boleta → *resumen diario* con estado 3 (RC). Es asíncrona: se envía,
  SUNAT devuelve un ticket y el job lo consulta cada minuto; solo cuando SUNAT acepta se anula la venta y vuelve el stock.
  El comando `sunat:check-voids` (cada 10 min) retoma las que se quedaron a medias. Plazo configurado: 7 días calendario
  (constante `MAX_DAYS` en `SunatVoidService`; confírmalo con la norma vigente). Pasado el plazo corresponde nota de crédito.
- **Dashboard**: ventas del día, estado de caja, pendientes/rechazados de SUNAT, stock bajo y gráfico de 7 días.
- **Reportes** (`/reports/sales`): ventas por día, tipo de comprobante y medio de pago, top 10 productos, utilidad bruta
  referencial y descarga CSV del registro de ventas.

### Antes de producción (importante)
- Esta base no se ha ejecutado contra SUNAT: prueba todo el ciclo en **beta** (emitir, ver CDR, anular factura y boleta).
- Las anulaciones (RA/RC) son la parte más sensible a detalles del servicio de SUNAT; valida con tu RUC de pruebas.
- Revisa la configuración de la cola (supervisor/systemd para `queue:work`) y los respaldos de la BD y de `storage/app/private`
  (XML, CDR y certificados deben conservarse).
- Pendiente: notas de crédito/débito, ventas a crédito, descuentos y consulta de validez del comprobante.

## Pruebas automatizadas
Incluye pruebas de `AmountInWords` (leyenda en letras de SUNAT) y de `SaleService` (IGV, correlativos, vuelto,
reglas de factura/boleta, rollback por stock insuficiente, caja cerrada y anulaciones).
```bash
php artisan test
```
Las migraciones usan `enum` y claves foráneas añadidas a `users`; para evitar diferencias con SQLite, configura en
`phpunit.xml` una base MySQL de pruebas (`DB_CONNECTION=mysql`, `DB_DATABASE=casamarket_test`).
También hay pruebas del asistente (`PeriodResolverTest` con fechas fijas, `AssistantServiceTest` con ambos tipos de API simulados
mediante `Http::fake()`: no consumen tokens), y `AiSettingsTest` (token cifrado y nunca mostrado, validaciones, prueba de conexión). Estas pruebas no tocan SUNAT (la cola se simula con `Queue::fake()`); el envío real se valida en el ambiente beta.

## Asistente de negocio con IA y voz (`/reports/assistant`)
El dueño o encargado conversa con un asistente que responde con **datos reales** del negocio: ventas del día, semana,
mes o un rango; comparación entre periodos; productos más vendidos; clientes con mayor consumo; medios de pago;
horas de mayor venta; stock bajo; estado de SUNAT y cajas abiertas.

### Activación (sin depender de un proveedor)
1. En `.env`: `APP_TIMEZONE=America/Lima` (imprescindible para que "hoy" y "esta semana" sean correctos).
2. `php artisan migrate` y entra como administrador a **Config. IA** (`/settings/assistant`).
3. Elige un atajo de proveedor (o "Otro servicio compatible con OpenAI"), escribe el **nombre exacto del modelo** y pega tu **token**.
4. Pulsa **Probar conexión**: comprueba URL, token, modelo y si soporta *tool calling*. Luego **Guardar**.

Soporta dos tipos de API, que cubren prácticamente cualquier proveedor:
- **Compatible con OpenAI** (`/chat/completions`): OpenAI, Google Gemini (modo compatible), Groq, OpenRouter, DeepSeek,
  Mistral, Together, y modelos propios con Ollama, LM Studio o vLLM (el token es opcional).
- **Anthropic** (`/messages`).

El token se guarda **cifrado** en la base de datos, nunca se vuelve a mostrar y solo se reemplaza si escribes uno nuevo.
Opciones avanzadas: tokens máximos, temperatura, parámetro de límite (`max_tokens` o `max_completion_tokens` para modelos
nuevos de OpenAI) y cabeceras extra. Requisito: el modelo debe soportar llamadas a funciones; si no, el asistente no puede
consultar tus datos (la prueba te lo avisa).

Alternativa por `.env` (sirve cuando no hay nada guardado en pantalla; lo guardado en pantalla tiene prioridad):
```env
ASSISTANT_DRIVER=openai_compatible     # o anthropic
ASSISTANT_BASE_URL=https://api.ejemplo.com/v1
ASSISTANT_API_KEY=...
ASSISTANT_MODEL=nombre-del-modelo
ASSISTANT_SHARE_CUSTOMER_NAMES=true
```
Acceso al asistente: solo admin y encargado, con límite de 20 consultas por minuto. Aplica `php artisan config:clear` tras cambiar el `.env`.

### Cómo funciona
- No se le da acceso a la base de datos. La IA solo puede llamar a 9 **herramientas de solo lectura**
  (`BusinessTools`) que consultan la sucursal del usuario y devuelven agregados (nunca teléfonos, correos ni direcciones;
  el documento del cliente se muestra parcialmente oculto, p. ej. `DNI ***678`).
- Cada pregunta puede encadenar varias consultas (p. ej. "resumen de hoy": ventas + comparación con ayer + top productos +
  stock bajo). Los resultados se tratan como datos, no como instrucciones, y no hay herramientas que modifiquen nada.
- El historial vive en el navegador (se envían las últimas 10 intervenciones); el servidor no guarda conversaciones.

### Voz
- **Hablar:** botón 🎙️ con dictado del navegador (Web Speech API, `es-PE`). Opción "enviar al terminar de hablar".
- **Escuchar:** las respuestas se leen con la voz en español del dispositivo (Speech Synthesis) y cada mensaje tiene
  "🔊 Escuchar". En modo voz el asistente responde en 3-4 frases, sin tablas, y los montos se leen como "soles".
- Funciona en Chrome, Edge y Safari; **requiere HTTPS** (o `localhost`) para usar el micrófono. Firefox no admite dictado.
- Privacidad: en Chrome el dictado lo procesa el servicio de voz de Google. Si no lo quieres, desactiva el micrófono y escribe.
- Si luego prefieres voces más naturales o transcripción propia, se puede cambiar por un servicio de TTS/STT sin tocar el resto.

### Costos y privacidad
Cada pregunta consume tokens de tu proveedor (suele ser poco: se envían resúmenes, no tablas completas). Con un proveedor
en la nube, tus datos de ventas y los nombres de clientes se envían a un tercero: indícalo en tu política de privacidad
(Ley 29733 de Protección de Datos Personales) o desactiva "Enviar nombres de clientes". Con un **modelo local**
(Ollama, LM Studio, vLLM) los datos no salen de tu servidor.
La URL base la define solo un administrador; apúntala únicamente a servicios de confianza.
