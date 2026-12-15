# Instalar CaserIA en un cliente

Cada cliente lleva una instalación propia: base de datos, `.env`, `APP_KEY`, certificado y RUC separados.
**Nunca copies tu carpeta de desarrollo completa:** contiene tu `.env`, certificados, registros y datos.

## 1. Preparar el paquete (en tu equipo)

Con todo guardado en Git y las pruebas aprobadas:

```
git archive --format=zip -o C:\respaldos\caseria_instalador.zip HEAD
```

Descomprime el zip en una carpeta nueva y, dentro de ella, ejecuta:

```
composer install --no-dev --optimize-autoloader
npm ci
npm run build
```

Borra `node_modules`. Esa carpeta es la que se entrega.

## 2. Crear la base de datos (en el cliente)

```sql
CREATE DATABASE caseria CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'caseria'@'localhost' IDENTIFIED BY 'UNA_CLAVE_LARGA';
CREATE USER 'caseria'@'127.0.0.1' IDENTIFIED BY 'UNA_CLAVE_LARGA';
GRANT ALL PRIVILEGES ON caseria.* TO 'caseria'@'localhost';
GRANT ALL PRIVILEGES ON caseria.* TO 'caseria'@'127.0.0.1';
```

En un hosting, la base y el usuario se crean desde su panel.
En XAMPP, ponle además contraseña al usuario `root`.

## 3. Configurar

Copia la plantilla que corresponda como `.env` y completa los valores `CAMBIAR`:

- PC de la tienda: `.env.tienda.example`
- Hosting o VPS: `.env.nube.example`

Después ejecuta, en este orden:

```
php artisan key:generate
php artisan migrate --force
php artisan db:seed --force
php artisan storage:link
php artisan config:cache
php artisan view:cache
```

`db:seed` se ejecuta **una sola vez** y muestra la contraseña inicial del administrador: anótala y cámbiala al entrar.
Cada vez que cambies el `.env`, repite `php artisan config:cache`.

## 4a. PC de la tienda (Windows + XAMPP)

1. Apunta Apache a la carpeta pública, en `C:\xampp\apache\conf\extra\httpd-vhosts.conf`:

   ```apache
   <VirtualHost *:80>
       DocumentRoot "C:/caseria/public"
       <Directory "C:/caseria/public">
           AllowOverride All
           Require all granted
       </Directory>
   </VirtualHost>
   ```

2. Instala Apache y MySQL como servicios desde el panel de XAMPP, para que arranquen con el equipo.
3. En PowerShell como administrador: `scripts\instalar-tareas.ps1` (envíos a SUNAT y respaldo diario).
4. Copia los respaldos de `C:\respaldos\caseria` fuera del equipo.

## 4b. Hosting o VPS

Requisitos: PHP 8.2 o superior con `pdo_mysql`, `soap`, `openssl`, `gd`, `zip`, `mbstring`, `dom` y `fileinfo`;
MySQL o MariaDB; HTTPS; acceso SSH; cron cada minuto; y poder apuntar el dominio a `public`.
**Si el hosting no permite alguno de estos puntos, usa un VPS.**

Cron:

```
* * * * * cd /ruta/caseria && php artisan schedule:run >> /dev/null 2>&1
```

`respaldo.ps1` es solo para Windows: en la nube configura los respaldos del proveedor e incluye
la base de datos, `storage/app` y el `.env`.

**Impresión:** la impresión directa en ticketera sale desde el servidor. En la nube, el servidor no alcanza
la impresora USB ni la red de la tienda: deja apagada la impresión automática e imprime el PDF desde el navegador.

## 5. Antes de emitir comprobantes reales

1. En Ajustes > Empresa: RUC, razón social, dirección, usuario SOL y certificado **del cliente**.
2. En Ajustes > Series, confirma que haya dos series de nota de crédito: una que empiece con F y otra con B.
   Prueba una boleta, una factura, una anulación y una nota de crédito con el ambiente SUNAT en **beta**.
3. Borra las pruebas: pon `ALLOW_SYSTEM_RESET=true`, ejecuta `php artisan config:cache` y usa Ajustes > Reiniciar datos.
   Después vuelve a `false` y repite `config:cache`. **Hazlo antes de cambiar el ambiente a producción:** desde ese momento el reinicio queda bloqueado para siempre.
   El reinicio no pone en cero los correlativos: define con el contador la serie y el número inicial.
   Luego cambia el ambiente a **producción**.
4. Comprueba que `/.env` responda 403 o 404.

## Probar que un respaldo sirve

Descomprime el zip del respaldo y cárgalo en una base **nueva**, nunca sobre la real:

```
C:\xampp\mysql\bin\mysql.exe -u root -p -e "CREATE DATABASE caseria_restaurado"
C:\xampp\mysql\bin\mysql.exe -u root -p caseria_restaurado -e "source C:/ruta/base_de_datos.sql"
```

Compara la cantidad de ventas y productos con la base original.
