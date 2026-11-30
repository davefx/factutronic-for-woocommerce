# Factutronic for WooCommerce: notas para Claude

Plugin gratuito de WordPress (GPL-2.0-or-later) que conecta WooCommerce con la API de Factutronic
(~/proyectos/factutronic, contrato en su `docs/openapi.yaml`). Pensado para WordPress.org: cadenas fuente en inglés,
traducción es_ES en `languages/` (regenerar con `wp i18n make-pot` y `wp i18n make-mo`).

## Pruebas

- `bin/test-local.sh`: la batería con pedidos en entradas y con HPOS (`FFW_HPOS=1`). La primera vez instala
  WordPress y WooCommerce en `~/.cache/factutronic-for-woocommerce` y arranca el contenedor MariaDB
  `ffw-test-mariadb` (127.0.0.1:33307, credenciales desechables `wp`/`wp`). No usa /tmp/wordpress: otros plugins
  de la máquina lo rehacen al probar.
- La API se simula con `tests/helpers/FakeFactutronic.php` (intercepta `https://api.factutronic.test`; una
  petición no prevista lanza excepción).
- Contrato contra un Factutronic real: `bin/live-factutronic.sh` arranca el binario de release en local (solo la
  API, sin worker: nada sale hacia la AEAT) con su propia base en el PostgreSQL de desarrollo, y
  `phpunit --testsuite live` emite facturas de verdad. Parar con `bin/live-factutronic.sh stop`.
- TDD obligatorio: primero la prueba que falla.

## Mapa

- `includes/InvoiceBuilder.php`: pedido → petición. Simplificada si no hay NIF y el total no pasa del límite de la
  tienda (400 o 3.000 €, lo decide la tienda; Factutronic solo comprueba el tope de 3.000). Tipos de IVA desde las
  tarifas de WooCommerce; recargo de equivalencia por parejas 21/5,2, 10/1,4, 4/0,5; exportaciones (E2),
  intracomunitarias (E5) y servicios fuera de España (N2) automáticos; el resto sin impuesto, con la exención de
  los ajustes o error.
- `includes/Orders.php`: emisión al pagar/completar, reintentos con Action Scheduler, estado (`_factutronic_*`),
  refresco cada 15 min de las pendientes. `includes/Refunds.php`: rectificativa por diferencias (R5/R1) o evaluación.
- `includes/Webhooks.php` (REST `factutronic/v1/webhook`, HMAC), `includes/Documents.php` (PDF por el servidor,
  la clave de API nunca sale), `includes/CustomerInvoiceEmail.php`, `includes/Checkout.php` (NIF clásico y bloques).
- `includes/Admin/`: ajustes (pestaña de WooCommerce, guía IZ860) y caja del pedido.
