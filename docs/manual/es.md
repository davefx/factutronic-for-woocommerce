---
title: "Factutronic para WooCommerce: el manual"
plugin_version: 1.0.1
language: es
translation: en.md
---

# Factutronic para WooCommerce: el manual

Desde VERI\*FACTU, una tienda española no puede limitarse a imprimir una factura y olvidarse de ella: cada factura tiene que quedar registrada, encadenada con la anterior, llevar un código QR y, en la mayoría de los casos, llegar a la AEAT. En Álava y Gipuzkoa el sistema se llama TicketBAI, y las reglas se parecen. Este plugin se encarga de todo eso en tu tienda WooCommerce, pasándole cada pedido a Factutronic.

[Factutronic](https://factutronic.com/) es el servicio de facturación que hace la parte difícil. Recibe una petición por factura y, a partir de ella, numera la factura, la calcula, encadena su registro de facturación, remite el registro a la AEAT (o a la Hacienda de Álava o de Gipuzkoa) en tu nombre y devuelve el PDF con su código QR. El plugin es el puente: convierte cada pedido pagado en esa petición, sigue lo que le pasa y se asegura de que tu cliente reciba el PDF.

En resumen, una vez configurado:

- cuando se paga un pedido (o se completa, según prefieras), se emite su factura: simplificada si el cliente no ha dado NIF, completa si lo ha dado;
- el número de la factura, su estado en la Administración tributaria y un enlace a su PDF aparecen en el pedido;
- el cliente recibe el PDF por correo y puede descargarlo desde Mi cuenta;
- un reembolso emite la factura rectificativa;
- si algo falla, el pedido te dice qué, y el plugin reintenta por su cuenta lo que se puede reintentar.

El plugin es gratuito. Factutronic es un servicio de pago: necesitas una cuenta y una clave de API.

He escrito este manual para la versión 1.0.1. Las capturas salen de una tienda de ejemplo, la Librería El Tintero, una librería y papelería de Valencia que vende libros, plumas estilográficas y cuadernos, y organiza un taller de caligrafía. Sus clientes y sus NIF son inventados. Las facturas de las capturas, en cambio, son de verdad: las ha emitido un Factutronic que funciona en una máquina de pruebas y que nunca remite nada a la AEAT. Por eso todas siguen «Pendiente de la Administración tributaria».

## Índice

1. [Requisitos e instalación](#requisitos-e-instalación)
2. [Tu cuenta de Factutronic: clave de API, emisor y series](#tu-cuenta-de-factutronic-clave-de-api-emisor-y-series)
3. [Ajustes](#ajustes)
4. [El apoderamiento a Factutronic en la AEAT (IZ860)](#el-apoderamiento-a-factutronic-en-la-aeat-iz860)
5. [El NIF al finalizar la compra](#el-nif-al-finalizar-la-compra)
6. [Cuándo se emite la factura](#cuándo-se-emite-la-factura)
7. [Factura simplificada o completa](#factura-simplificada-o-completa)
8. [Impuestos](#impuestos)
9. [La factura en el pedido](#la-factura-en-el-pedido)
10. [El PDF de la factura](#el-pdf-de-la-factura)
11. [Reembolsos y facturas rectificativas](#reembolsos-y-facturas-rectificativas)
12. [Lo que recibe tu cliente: correo y Mi cuenta](#lo-que-recibe-tu-cliente-correo-y-mi-cuenta)
13. [Cambios de estado: webhooks y la consulta cada 15 minutos](#cambios-de-estado-webhooks-y-la-consulta-cada-15-minutos)
14. [Errores y reintentos](#errores-y-reintentos)
15. [Preguntas frecuentes y problemas](#preguntas-frecuentes-y-problemas)
16. [Para desarrolladores: hooks y plantillas](#para-desarrolladores-hooks-y-plantillas)

## Requisitos e instalación

Necesitas WordPress 6.4 o posterior, PHP 8.0 o posterior y WooCommerce 8.9 o posterior. El plugin funciona con las tablas de pedidos de WooCommerce (HPOS) y con el almacenamiento antiguo en entradas, y con las dos formas de finalizar la compra: la clásica y la de bloques.

También necesitas una cuenta de Factutronic (lo verás en la sección siguiente).

El plugin viene en un archivo zip, `factutronic-for-woocommerce.zip`. Para instalarlo, ve a **Plugins → Añadir nuevo plugin** en el escritorio de WordPress, pulsa **Subir plugin** arriba, elige el archivo zip, pulsa **Instalar ahora** y luego **Activar plugin**. No lo descomprimas antes: WordPress lo quiere tal cual. Si WooCommerce no está activo, WordPress te pedirá que lo actives antes.

El plugin estará pronto en el directorio de plugins de WordPress.org, y entonces podrás buscarlo por su nombre en **Plugins → Añadir nuevo plugin** y recibir sus actualizaciones como cualquier otro.

Mientras el plugin no esté configurado, la pantalla de plugins y la lista de pedidos te recuerdan que todavía no se están emitiendo facturas. **Configurarlo** te lleva a los ajustes.

![Aviso en la pantalla de plugins: «Factutronic todavía no está emitiendo facturas. Configurarlo»](images/es/notice-not-configured.png)

Hasta entonces no se factura nada. Los pedidos pagados mientras el plugin no está configurado solo reciben su factura si más adelante pasan a un estado que la emite (por ejemplo, cuando los marcas como **Completado**); si no, emítela a mano desde cada pedido (lo verás en [La factura en el pedido](#la-factura-en-el-pedido)).

## Tu cuenta de Factutronic: clave de API, emisor y series

Al plugin le importan tres cosas de Factutronic:

- **La clave de API**: lo que usa el plugin para hablar con Factutronic en tu nombre. Las claves que empiezan por `ft_live_` emiten facturas reales; las que empiezan por `ft_test_` son para pruebas, y nada de lo que se emite con ellas llega a la Administración tributaria.
- **El emisor**: la empresa o el profesional que emite las facturas, con su NIF, su nombre, su domicilio y su territorio. El territorio decide el sistema: VERI\*FACTU en territorio común (y en Canarias, Ceuta y Melilla), TicketBAI en Álava y Gipuzkoa. Una cuenta de Factutronic puede tener varios emisores; la tienda factura como uno de ellos.
- **Las series**: la numeración. Las facturas necesitan una serie ordinaria (por ejemplo `W-`, que da `W-0001`, `W-0002`...) y los reembolsos, una serie rectificativa (por ejemplo `WR-`). La rectificativa solo es opcional si nunca haces reembolsos.

La cuenta, la clave de API, el emisor y sus series te los da Factutronic, en [factutronic.com](https://factutronic.com/). Guarda la clave para ti: quien la tenga puede emitir facturas en tu nombre. El plugin no la vuelve a mostrar entera una vez guardada y nunca la envía al navegador: hasta los PDF que descargan tus clientes pasan por tu propia web.

## Ajustes

Los ajustes están en **WooCommerce → Ajustes → Factutronic**. El enlace **Ajustes** bajo el nombre del plugin, en la pantalla de plugins, también te lleva allí.

### Conexión

La primera vez, pega tu **Clave de API** y pulsa **Guardar cambios**. Mientras la clave no esté guardada, el plugin no puede pedirle a Factutronic tus emisores y tus series, así que el **Emisor** y las dos series son cuadros de texto donde podrías escribir el NIF y los códigos de las series a mano.

![La sección Conexión antes de guardar la clave de API: el emisor y las series son cuadros de texto](images/es/settings-empty.png)

En cuanto guardas la clave, esos cuadros se convierten en listas con tus emisores y tus series. Elige el **Emisor**, la **Serie de facturas** (solo aparecen las series ordinarias) y la **Serie rectificativa** (solo las rectificativas), y vuelve a guardar.

Arriba, un recuadro resume el emisor con el que factura la tienda: su nombre, su NIF y su territorio (por ejemplo, «Territorio común»). Si el emisor todavía tiene que dar su apoderamiento a Factutronic en la AEAT, el recuadro también te explica cómo; es la sección siguiente. Si la tienda no puede recibir los avisos de Factutronic al instante, el recuadro también lo dice (lo verás en [Cambios de estado](#cambios-de-estado-webhooks-y-la-consulta-cada-15-minutos)).

![La sección Conexión con la clave de API guardada: el recuadro del emisor con la guía del IZ860, y el emisor y las series como listas](images/es/settings-connection.png)

Si Factutronic no ha respondido al guardar (una clave equivocada, un problema de red), el recuadro se pone en rojo y dice por qué: «Factutronic no ha respondido: ...».

Las listas de emisores y series se guardan diez minutos. Si acabas de crear una serie en Factutronic y no está en la lista, guarda los ajustes: al guardar siempre se vuelven a leer.

### Facturas

La segunda sección decide cómo se factura cada pedido.

![La sección Facturas: cuándo emitir la factura, el límite de las simplificadas, el NIF por encima del límite, las líneas sin impuesto, el motivo de la exención y los reembolsos](images/es/settings-invoices.png)

| Ajuste | Opciones | Qué hace |
| --- | --- | --- |
| Emitir la factura | Al pagarse el pedido (por defecto); Al completarse el pedido; Solo a mano, desde el pedido | Cuándo emite el plugin la factura. Lo verás en [Cuándo se emite la factura](#cuándo-se-emite-la-factura). |
| Facturas simplificadas hasta | 3.000 € (venta al por menor y demás actividades del art. 4.2 del RD 1619/2012), por defecto; 400 € (cualquier otra actividad) | El total más alto, impuestos incluidos, con el que un cliente sin NIF recibe factura simplificada. Lo verás en [Factura simplificada o completa](#factura-simplificada-o-completa). |
| NIF por encima del límite | Activado (por defecto) o desactivado | Hace obligatorio el campo NIF al finalizar la compra cuando el pedido supera ese límite. |
| Líneas sin impuesto en España | No facturar (el pedido queda marcado), por defecto; E1: exenta por el art. 20 LIVA; E6: exenta por otras causas; N1: no sujeta (arts. 7 y 14 LIVA) | Qué significa una línea sin impuesto cuando la venta es en España. Lo verás en [Líneas sin impuesto en España](#líneas-sin-impuesto-en-españa-exenciones). |
| Motivo de la exención | Texto libre | La causa legal que figura en la factura junto a esas líneas, por ejemplo «Exenta por el art. 20.Uno.9 LIVA». Es obligatorio si eliges E1, E6 o N1. |
| Reembolsos | Emitir la factura rectificativa (por defecto); Abrir una evaluación en Factutronic y decidir allí | Qué hace un reembolso. Lo verás en [Reembolsos y facturas rectificativas](#reembolsos-y-facturas-rectificativas). |

Al guardar los ajustes, además, se comprueba el emisor con Factutronic y, si tu web usa HTTPS, se registra la dirección donde Factutronic avisa a la tienda.

Al final del todo, antes de **Guardar cambios**, un enlace discreto, **Más plugins**, muestra en la misma página los demás plugins del autor. La lista viene con el propio plugin: no se descarga nada para mostrarla, salvo los iconos de los plugins, que tu navegador carga desde WordPress.org.

## El apoderamiento a Factutronic en la AEAT (IZ860)

Factutronic remite tus registros VERI\*FACTU a la AEAT como representante tuyo. Para eso, la AEAT necesita tu permiso: un apoderamiento para el trámite IZ860, que se da una sola vez, en la Sede electrónica de la AEAT, con tu certificado electrónico o Cl@ve. No tienes que darle tu certificado a nadie: solo nombras a Factutronic tu representante para ese trámite.

Mientras Factutronic no sepa que lo has hecho, el recuadro del emisor en los ajustes te lo explica paso a paso, con el NIF que tienes que indicar como apoderado. En resumen: entra en el «Registro de apoderamientos» de la AEAT, elige el alta de un apoderamiento para trámites concretos, indica el NIF de Factutronic, selecciona el trámite IZ860 y una vigencia de hasta cinco años, y confirma. **Abrir la Sede de la AEAT** te lleva a la página adecuada.

Luego vuelve a los ajustes y avisa a Factutronic. **Válido hasta (opcional)** es el último día de vigencia del apoderamiento, la fecha que elegiste en la AEAT. Si la escribes aquí, Factutronic te avisará antes de que caduque. Después pulsa **Ya lo he otorgado**. El botón solo avisa a Factutronic: no guarda ningún otro cambio que hayas hecho en los ajustes, así que guárdalos antes con **Guardar cambios**.

![El recuadro del emisor tras «Ya lo he otorgado»: «Apoderamiento IZ860 declarado: se confirma cuando la AEAT acepte la primera factura»](images/es/settings-declared.png)

A partir de ahí, el recuadro solo dice que el apoderamiento está declarado. Se confirma cuando la AEAT acepta la primera factura, y entonces el recuadro desaparece de los ajustes.

Dos cosas que conviene saber:

- Puedes empezar a vender antes de darlo. Las facturas se emiten y se numeran como siempre; lo que espera es su remisión a la AEAT, que se reanuda en cuanto declaras el apoderamiento.
- Si más adelante la AEAT dice que Factutronic no tiene tu apoderamiento, o el tuyo está a punto de caducar, aparece un aviso en rojo arriba del escritorio: «La AEAT indica que Factutronic no tiene tu apoderamiento: las facturas quedan retenidas hasta que lo otorgues» o «Tu apoderamiento a Factutronic en la AEAT está a punto de caducar». **Ver cómo resolverlo** te lleva a los ajustes, donde vuelve a estar la guía. Estos avisos llegan por webhook, así que necesitan HTTPS (lo verás en [Cambios de estado](#cambios-de-estado-webhooks-y-la-consulta-cada-15-minutos)).

Los emisores de Álava y Gipuzkoa usan TicketBAI, que no necesita este apoderamiento, así que a ellos nunca les aparece la guía.

## El NIF al finalizar la compra

Una factura completa necesita el NIF del cliente, así que el plugin añade un campo **NIF** a la página de finalizar compra. Funciona con las dos que ofrece WooCommerce.

En la **página clásica** (el shortcode `[woocommerce_checkout]`), el campo va en los detalles de facturación, justo después del nombre (y del nombre de la empresa, si tu página lo pide). Mientras el cliente está en el campo, aparece la indicación «Solo si necesitas factura completa.».

![Los detalles de facturación de la página clásica con el campo «NIF», seleccionado, y su indicación «Solo si necesitas factura completa.»](images/es/checkout-classic.png)

En la **página de bloques**, el campo va en el formulario de la dirección. Si el pedido se envía, aparece en la dirección de envío, y también en la de facturación cuando el cliente da una distinta; para la factura cuenta la de facturación.

![El formulario de dirección de la página de bloques con el campo «NIF»](images/es/checkout-blocks.png)

El campo es opcional, con dos excepciones que detienen el pedido hasta que se corrigen:

- **Pedidos por encima del límite.** Si **NIF por encima del límite** está activado y el total del pedido supera el límite de las facturas simplificadas, el campo pasa a ser obligatorio: «En los pedidos de más de 3.000,00 € necesitamos tu NIF para la factura.».
- **NIF españoles no válidos.** Cuando el país de facturación es España, el NIF tiene que ser un DNI, un NIE o un NIF válido (con su letra o dígito de control): «El NIF no es válido.». Los identificadores de otros países no se comprueban.

![La página clásica detiene un pedido de 3.450 € sin NIF: «En los pedidos de más de 3.000,00 € necesitamos tu NIF para la factura.»](images/es/checkout-nif-required.png)

En la pantalla del pedido, el NIF aparece en la dirección de facturación, bajo el nombre (o la empresa). Puedes cambiarlo editando la dirección de facturación con el icono del lápiz: el campo también está allí. Es útil cuando un cliente pide factura completa después de pagar, siempre que la factura no se haya emitido todavía.

![La dirección de facturación de un pedido con el NIF del cliente debajo](images/es/order-full-billing.png)

## Cuándo se emite la factura

Lo decide el ajuste **Emitir la factura**:

- **Al pagarse el pedido** (por defecto): cuando WooCommerce registra el pago o cuando el pedido pasa a **Procesando**. Los pedidos que pasan directamente a **Completado** también se facturan.
- **Al completarse el pedido**: solo cuando el pedido pasa a **Completado**.
- **Solo a mano, desde el pedido**: nunca automáticamente. Emites cada factura con la acción del pedido **Emitir factura con Factutronic** (lo verás en [La factura en el pedido](#la-factura-en-el-pedido)).

Ten en cuenta cómo se comportan tus métodos de pago. Con tarjeta, PayPal y similares, el pedido queda pagado y pasa a Procesando en cuanto el cliente paga. Un pedido por transferencia espera **En espera** hasta que recibes el dinero y lo pasas tú a Procesando. El contra reembolso es especial: WooCommerce pasa esos pedidos a Procesando al momento, antes de que nadie haya pagado, así que con «Al pagarse el pedido» su factura se emite al finalizar la compra. Si cobras contra reembolso y prefieres facturar cuando hayas cobrado, elige «Al completarse el pedido».

Hay reglas que se cumplen siempre:

- Un pedido solo se factura automáticamente una vez. Si ya tiene su factura, o si el intento acabó en un error que tienes que corregir, el plugin no lo vuelve a intentar por su cuenta cuando el pedido cambia de estado.
- Un mismo pedido nunca recibe dos facturas, aunque se envíe dos veces (por ejemplo, tras un fallo de red): Factutronic lo reconoce y responde con la factura que ya emitió.
- Los pedidos con total cero no se facturan.
- La fecha de la factura es el día en que se emite. Si el pedido se pagó un día anterior (por ejemplo, una transferencia que confirmas unos días después), la factura también recoge la fecha de la operación, el día del pago.

## Factura simplificada o completa

La ley permite una factura simplificada (el antiguo «tique») cuando el total no es demasiado alto, y en ella no hace falta identificar al cliente. El plugin decide en cada pedido:

| El cliente... | Total, impuestos incluidos | Factura |
| --- | --- | --- |
| ha dado su NIF | cualquiera | Completa (F1), con el nombre, el NIF y la dirección del cliente |
| no ha dado su NIF | hasta el límite | Simplificada (F2), sin datos del cliente |
| no ha dado su NIF | por encima del límite | Completa (F1), con el nombre y la dirección del cliente |

La última fila solo se da si desactivas **NIF por encima del límite**: con el ajuste activado (por defecto), la página de finalizar compra no deja pasar un pedido por encima del límite sin NIF.

El límite es el ajuste **Facturas simplificadas hasta**. El límite general es de 400 € (artículo 4.1 del Reglamento de facturación, RD 1619/2012). Sube a 3.000 € en las actividades que enumera su artículo 4.2, entre ellas la venta al por menor a consumidores. El plugin empieza en 3.000 €, porque la mayoría de las tiendas venden al por menor; si la tuya vende servicios, o vende a otras empresas, elige 400 €. El plugin se fía de lo que elijas; Factutronic solo comprueba que ninguna simplificada pase de 3.000 €. Si no tienes claro cuál te corresponde, pregúntale a tu asesor. La librería de ejemplo vende al por menor, así que usa 3.000 €.

Quién es el cliente depende también del NIF y del país de facturación:

- **España**: un NIF de sociedad (un CIF, que empieza por una letra como la B), o un pedido con nombre de empresa, es una empresa; cualquier otro es un particular.
- **Otro país de la UE**: con NIF (su número de IVA), una empresa de ese país.
- **Fuera de la UE**: una empresa si el pedido lleva nombre de empresa; si no, un particular.

El nombre que figura en una factura completa es el de la empresa, si el pedido la tiene, o el del cliente. La dirección es la de facturación.

## Impuestos

El plugin no decide los impuestos: los decide WooCommerce, con las tarifas que configuras en **WooCommerce → Ajustes → Impuesto**. En cada línea del pedido (productos, envío y cuotas), el plugin mira qué tarifas le ha aplicado WooCommerce y le dice a Factutronic qué significan. Factutronic recalcula todos los importes a partir de las líneas, y lo que calcula es lo que vale.

Las líneas van con su precio después de los descuentos y sin impuestos. El envío aparece como «Envío: » seguido del nombre del método de envío.

### IVA, IGIC e IPSI

Una línea con una sola tarifa española es una línea sujeta a ese tipo: 21 %, 10 %, 4 % o el que haya aplicado WooCommerce. El impuesto es el del territorio del emisor: IVA en general, IGIC en Canarias, IPSI en Ceuta y Melilla. El plugin lee el territorio de Factutronic al guardar los ajustes. Un tipo del 0 % cuenta como si no hubiera impuesto (lo verás más abajo), salvo con el IGIC, donde el 0 % es un tipo de verdad.

Las tarifas sin país (para cualquier país) también cuentan como españolas.

### Recargo de equivalencia

Cuando vendes a un comerciante en recargo de equivalencia, cada línea lleva IVA más el recargo. En WooCommerce, eso son dos tarifas en la misma línea: el IVA con prioridad 1 y el recargo con prioridad 2. El plugin reconoce las parejas 21 % y 5,2 %, 10 % y 1,4 %, y 4 % y 0,5 %, y la factura muestra los dos.

![La factura de un comerciante en recargo de equivalencia: cada línea con IVA del 21 % y recargo del 5,2 %](images/es/pdf-surcharge.png)

Cómo reciben la segunda tarifa las líneas de ese comerciante depende de ti: una clase de impuesto con las dos tarifas y una forma de aplicarla a esos clientes (por ejemplo, un plugin que cambie la clase de impuesto según el perfil del usuario). Cualquier otra combinación de dos o más tarifas en una línea es un error: «“...” tiene varios impuestos que no son IVA más su recargo de equivalencia.», con el nombre de la línea entre comillas latinas.

Ojo también con el envío de esos pedidos. Por defecto, WooCommerce aplica al envío la clase de impuesto de los artículos del carrito, así que toma la del recargo; si sus tarifas no tienen marcada la casilla **Envío**, la línea de envío va sin impuesto y el pedido queda marcado con un error («“Envío: ...” no lleva impuesto...»). Marca **Envío** en las dos tarifas de la clase, o elige **Estándar** en **Clase de impuesto de envío**, en **WooCommerce → Ajustes → Impuesto**.

### Ventas fuera de España: exportaciones y entregas intracomunitarias

Si configuras WooCommerce para que algunas ventas fuera de España no lleven impuesto, el plugin las reconoce por el país de facturación y da a cada línea su exención, con la causa impresa en la factura:

| Venta | Línea | En la factura |
| --- | --- | --- |
| A una empresa de otro país de la UE, con su número de IVA | Bienes | E5, «Entrega intracomunitaria exenta (art. 25 LIVA)» |
| A cualquier cliente de fuera de la UE | Bienes | E2, «Exportación exenta (art. 21 LIVA)» |
| A cualquier cliente de fuera de España | Servicios (productos virtuales o descargables, envío, cuotas) | N2, «Operación no sujeta al IVA español por reglas de localización (arts. 69 y 70 LIVA)» |

La tienda de ejemplo vendió quince ejemplares de una novela a una librería de París que dio su número de IVA. El pedido muestra el número de IVA bajo la empresa:

![La dirección de facturación del pedido de París, con el número de IVA de la librería](images/es/order-intra-eu-billing.png)

Su factura es una factura completa sin IVA: la columna del impuesto de la línea dice E5, y la causa de la exención figura en las notas del final:

![La factura de la entrega intracomunitaria: sin IVA, con la causa «Entrega intracomunitaria exenta (art. 25 LIVA)»](images/es/pdf-intra-eu.png)

Una exportación puede ser perfectamente una factura simplificada, como esta de dos libros y un cuaderno enviados a Zúrich a una clienta que no dio NIF:

![Una factura simplificada de una exportación a Suiza, con la causa «Exportación exenta (art. 21 LIVA)»](images/es/pdf-export.png)

Las ventas con IVA de otros países de la UE (la ventanilla única, OSS) todavía no se admiten. Una línea con una tarifa de otro país es un error: «“...” lleva un IVA extranjero (ventas en ventanilla única, OSS). Factutronic todavía no emite facturas OSS.».

### Líneas sin impuesto en España: exenciones

Una línea sin impuesto en una venta en España (y cualquier otra línea sin impuesto que no entre en los casos anteriores) tiene que decir por qué. Eso se indica una vez, en **Líneas sin impuesto en España** y **Motivo de la exención**:

- **E1: exenta por el art. 20 LIVA**: operaciones exentas como la enseñanza, la sanidad o algunos servicios culturales;
- **E6: exenta por otras causas**;
- **N1: no sujeta (arts. 7 y 14 LIVA)**.

El motivo que escribas figura en la factura. Hasta que elijas una opción y escribas el motivo, esos pedidos no se facturan: quedan marcados con el error «“...” no lleva impuesto. Indica la exención de las líneas sin impuesto en WooCommerce > Ajustes > Factutronic.», que es justo lo que le pasó al taller de caligrafía de la tienda de ejemplo (lo verás en [Errores y reintentos](#errores-y-reintentos)).

El ajuste vale para todas las líneas sin impuesto de la tienda. Si tienes operaciones exentas por motivos distintos, necesitarás que un desarrollador ajuste la petición con el hook `factutronic_invoice_request` (lo verás en [Para desarrolladores](#para-desarrolladores-hooks-y-plantillas)).

## La factura en el pedido

Cada pedido tiene un recuadro **Factutronic** arriba de su columna derecha. Cuando la factura está emitida, muestra su número, su tipo y su estado, y un enlace al PDF.

![El recuadro Factutronic de un pedido con factura simplificada: W-0007 · F2, Pendiente de la Administración tributaria, PDF](images/es/order-simplified-box.png)

El tipo es el que usa la AEAT:

| Tipo | Factura |
| --- | --- |
| F1 | Factura completa |
| F2 | Factura simplificada |
| R1 | Rectificativa de una factura completa |
| R5 | Rectificativa de una factura simplificada |

El estado es lo que ha dicho de ella la Administración tributaria:

| Estado | Significado |
| --- | --- |
| Pendiente de la Administración tributaria | Emitida; su registro está en cola o camino de la AEAT. |
| Aceptada por la AEAT | La AEAT ha aceptado el registro. Cuando la AEAT devuelve un código seguro de verificación, aparece como «CSV». |
| Aceptada por la AEAT con errores | Aceptada, con algún problema que señala la AEAT. El mensaje aparece en rojo. |
| Rechazada | La AEAT o la Hacienda foral ha rechazado el registro. El mensaje dice por qué, y el pedido recibe una nota. |
| Pendiente de firma | Solo TicketBAI: emitida, a la espera de su firma. El PDF llega después. |
| Recibida por la Hacienda foral | Solo TicketBAI: la Hacienda de Álava o de Gipuzkoa la ha recibido. Debajo aparece el código TicketBAI. |
| Recibida por la Hacienda foral con avisos | Solo TicketBAI: recibida, con avisos. |
| Anulada | La factura se anuló en Factutronic. |

Antes de emitirse la factura, el recuadro dice «Todavía sin factura.», salvo que haya pasado algo: un error que corregir, o que no se pudo contactar con Factutronic (lo verás en [Errores y reintentos](#errores-y-reintentos)).

Cada paso deja además una nota en el pedido, como «Factutronic: factura W-0007 emitida.».

![Las notas del pedido: «Factutronic: factura W-0007 emitida.»](images/es/order-simplified-notes.png)

Una factura completa se ve igual en el recuadro, con el tipo F1:

![El recuadro Factutronic de un pedido con factura completa: tipo F1](images/es/order-full-box.png)

En la caja **Acciones del pedido**, a la derecha, el plugin añade una acción:

- **Emitir factura con Factutronic**, mientras el pedido no tiene su factura: para emitirla a mano (con «Solo a mano, desde el pedido») o de nuevo después de corregir un error. Elígela y pulsa el botón de la flecha que hay al lado, o **Actualizar**.
- **Actualizar el estado de la factura en Factutronic**, cuando ya la tiene: le pide a Factutronic el último estado de la factura y de las rectificativas del pedido, y vuelve a intentar las rectificativas de los reembolsos que fallaron (lo verás en [Reembolsos y facturas rectificativas](#reembolsos-y-facturas-rectificativas)). Para el estado, rara vez la necesitarás, porque el plugin lo mantiene al día por su cuenta (lo verás en [Cambios de estado](#cambios-de-estado-webhooks-y-la-consulta-cada-15-minutos)).

![La caja Acciones del pedido con «Emitir factura con Factutronic» elegida](images/es/order-error-actions.png)

Si cancelas un pedido que ya tiene factura, la factura sigue siendo válida: una factura emitida no se puede borrar. El plugin te lo recuerda con una nota: si devuelves el dinero, haz un reembolso, que emite la factura rectificativa.

## El PDF de la factura

Factutronic genera el PDF de cada factura: los datos y el logotipo de tu emisor, los del cliente (en las completas), las líneas, el desglose de impuestos y el código QR que permite a cualquiera cotejar la factura con la Administración tributaria, con la leyenda «VERI\*FACTU» cuando corresponde.

![El PDF de una factura simplificada: el logotipo y los datos de la tienda, las líneas, el desglose del IVA y el código QR](images/es/pdf-simplified.png)

Una factura completa lleva además el nombre, el NIF y la dirección del cliente:

![El PDF de una factura completa a un cliente con NIF](images/es/pdf-full.png)

El enlace **PDF** del recuadro del pedido lo abre. El plugin se lo pide a Factutronic cada vez, a través de tu propia web, así que la clave de API nunca llega al navegador. Sus rótulos están en español cuando quien lo pide usa español, catalán, gallego o euskera, y en inglés en los demás casos; la leyenda de la Administración tributaria va siempre en español.

Las facturas TicketBAI solo tienen PDF cuando están firmadas, porque el código TicketBAI va en él. Hasta entonces, el recuadro no muestra el enlace al PDF.

## Reembolsos y facturas rectificativas

Una factura emitida no se puede cambiar ni borrar. Cuando devuelves dinero, la ley pide una factura rectificativa, y el plugin la emite cuando haces el reembolso en WooCommerce, desde el pedido, como siempre.

Con **Reembolsos** en «Emitir la factura rectificativa» (por defecto), el reembolso se convierte en una rectificativa por diferencias, en la serie rectificativa: R5 si la original era simplificada, R1 si era completa. Sus líneas son las reembolsadas, con cantidades negativas.

La tienda de ejemplo reembolsó una pluma estilográfica que llegó dañada. En el pedido, el reembolso se ve como siempre en WooCommerce:

![Los artículos del pedido con el reembolso de la pluma, «Llegó dañada en el transporte»](images/es/order-refund-items.png)

Y el recuadro Factutronic muestra las dos facturas: la original y la rectificativa, cada una con su estado y su PDF.

![El recuadro Factutronic con la factura original (F2) y su rectificativa (R5)](images/es/order-refund-box.png)

El PDF de la rectificativa lleva la pluma reembolsada como una línea en negativo y dice qué factura corrige:

![El PDF de la factura rectificativa, con la pluma reembolsada en negativo y la referencia a la factura original](images/es/pdf-rectificative.png)

Siempre que puedas, reembolsa artículos, indicando las cantidades en las líneas del pedido. Si solo escribes un importe, el plugin puede emitir igualmente la rectificativa siempre que todas las líneas del pedido tengan el mismo impuesto (por ejemplo, todas al 21 %): se convierte en una sola línea, «Reembolso: » seguido del motivo que hayas escrito. Si el pedido mezcla impuestos (libros al 4 % y plumas al 21 %), un importe a secas no se puede repartir entre ellos, así que el plugin abre en su lugar una evaluación en Factutronic, y el pedido recibe una nota que lo dice. Una evaluación es una tarea pendiente en Factutronic, donde decides cómo rectificar la factura.

Con **Reembolsos** en «Abrir una evaluación en Factutronic y decidir allí», cada reembolso abre una evaluación y ninguno emite la rectificativa por sí mismo.

Cada rectificativa deja también una nota en el pedido («Factutronic: factura rectificativa WR-0002 emitida para la factura W-0012.») y se envía al cliente por correo como cualquier factura.

Lo que impide una rectificativa:

- **No hay serie rectificativa.** El reembolso se hace, pero el recuadro dice «Reembolso sin rectificativa: No hay serie rectificativa en los ajustes.», seguido de «Corrígelo y usa la acción del pedido “Actualizar el estado de la factura en Factutronic”: también vuelve a intentar la rectificativa.». Elige una serie rectificativa en los ajustes y haz justo eso: el reembolso tiene su rectificativa, y el recuadro la muestra bajo la factura original.
- **El pedido todavía no tiene factura.** No se rectifica nada: no hay nada que rectificar. Cuando más adelante emitas la factura del pedido con **Emitir factura con Factutronic**, sus reembolsos se procesan justo después.

## Lo que recibe tu cliente: correo y Mi cuenta

En cuanto el PDF de una factura está listo, el cliente lo recibe por correo, adjunto. Lo mismo pasa con cada factura rectificativa. En VERI\*FACTU eso ocurre en el momento de emitir la factura; en TicketBAI, cuando está firmada.

El correo es un correo de WooCommerce como los demás, llamado **Factura de Factutronic**, en **WooCommerce → Ajustes → Correos electrónicos**. Allí puedes desactivarlo y cambiar su asunto, su encabezado y el contenido adicional. El asunto por defecto es «Factura {invoice_number} de tu pedido {order_number}», y el encabezado, «Tu factura».

![Los ajustes del correo «Factura de Factutronic» en WooCommerce → Ajustes → Correos electrónicos](images/es/email-settings.png)

Debajo de estos ajustes, las versiones recientes de WooCommerce muestran una vista previa del correo. En la versión 1.0.0 del plugin esa vista previa no consigue mostrar este correo y enseña un error en su lugar; como dice el propio error, los correos que reciben tus clientes no se ven afectados.

El mensaje en sí es breve: saluda al cliente y le dice qué factura lleva adjunta. Usa el diseño de los correos de tu WooCommerce.

![El correo «Tu factura»: «Te adjuntamos la factura W-0007 de tu pedido...»](images/es/email.png)

Si no se puede obtener el PDF cuando el correo va a salir, el correo no se envía y el pedido recibe una nota: «Factutronic: no se ha enviado el correo con la factura.», seguida del motivo.

Los clientes con cuenta tienen además sus facturas en **Mi cuenta**. La lista de pedidos tiene un botón por cada factura del pedido, rectificativas incluidas:

![Mi cuenta → Pedidos, con los botones «Factura W-0007» y «Factura WR-0002»](images/es/my-account-orders.png)

Y la página de cada pedido acaba con una sección **Facturas** con enlaces a ellas:

![La sección Facturas al final de un pedido en Mi cuenta](images/es/my-account-invoices.png)

Solo pueden abrir esos PDF el cliente que hizo el pedido (o quien tenga el enlace del pedido con su clave, como en los correos de pedidos) y el personal de la tienda.

## Cambios de estado: webhooks y la consulta cada 15 minutos

Tras emitir una factura, Factutronic remite su registro a la Administración tributaria, y la respuesta llega después. El plugin se entera de dos maneras:

- **Al instante, por webhook.** Al guardar los ajustes, el plugin registra en Factutronic la dirección de tu tienda, y Factutronic le avisa de cada cambio: una factura aceptada o rechazada, firmada o recibida (TicketBAI), anulada, y los avisos sobre el apoderamiento IZ860. Cada aviso va firmado, y el plugin descarta cualquiera que no lo esté. Esto solo funciona si tu web usa HTTPS. Si no, el recuadro del emisor en los ajustes dice «Los cambios de estado llegan cada 15 minutos: Factutronic solo puede avisar a la tienda al instante si usa HTTPS.».
- **Cada 15 minutos, preguntando.** Una tarea programada (el Action Scheduler de WooCommerce) le pregunta a Factutronic por las facturas que siguen pendientes de la Administración tributaria o de su firma, de 50 en 50. Funciona aunque no haya HTTPS y recoge cualquier aviso que no haya llegado.

No tienes que hacer nada para ninguna de las dos. Si cambias la dirección de tu web, guarda una vez los ajustes de Factutronic: el plugin registra la nueva y da de baja la anterior.

## Errores y reintentos

Hay dos clases de problemas, y el plugin los trata de forma distinta.

**No se puede contactar con Factutronic** (un fallo de red, un tiempo de espera agotado, Factutronic saturado o con fallos). Esto se arregla solo, así que el plugin lo vuelve a intentar por su cuenta: al cabo de 1 minuto, luego de 5 y de 15 minutos, de media hora, de 1, 3, 6 y 12 horas. Mientras tanto, el recuadro dice «No se pudo contactar con Factutronic; se reintenta automáticamente.», y el pedido tiene una nota con el motivo. Si tras el último intento sigue fallando, el pedido queda marcado con el error, como en el caso siguiente.

![El recuadro Factutronic de un pedido a la espera de un reintento: «No se pudo contactar con Factutronic; se reintenta automáticamente.»](images/es/order-pending-box.png)

Las notas del pedido dicen lo mismo, con el motivo por el que falló la conexión:

![La nota del mismo pedido: «No se puede contactar con Factutronic; se reintentará automáticamente.», con el motivo](images/es/order-pending-notes.png)

**Algo que tienes que corregir tú**: una línea sin impuesto y sin exención, una tarifa que el plugin no entiende, un emisor o una serie que no existen, datos que Factutronic rechaza. Volver a intentarlo no serviría de nada, así que el plugin se detiene, escribe el error en rojo en el recuadro y lo añade a las notas del pedido. En la tienda de ejemplo, el taller de caligrafía está configurado sin impuesto, y la tienda todavía no ha elegido la exención de las líneas sin impuesto:

![El recuadro Factutronic con el error «“Taller de caligrafía (sábado por la mañana)” no lleva impuesto...» y «Corrígelo y usa la acción del pedido “Emitir factura con Factutronic”.»](images/es/order-error-box.png)

Corrige lo que dice el mensaje (aquí, elegir E1 en **Líneas sin impuesto en España** y escribir el motivo) y luego, en el pedido, elige **Emitir factura con Factutronic** en **Acciones del pedido** y pulsa la flecha. Los errores de Factutronic llevan un código entre paréntesis, y los campos que han fallado, lo que ayuda si tienes que consultar a su soporte.

La rectificativa de un reembolso se comporta igual: se reintenta sola si no se puede contactar con Factutronic y, si no, el recuadro dice «Reembolso sin rectificativa: » seguido del motivo. Como el pedido ya tiene su factura, la acción para volver a intentarlo es **Actualizar el estado de la factura en Factutronic**: emite las rectificativas que fallaron, y deja como están las que esperan un reintento automático y las que tienen una revisión abierta.

## Preguntas frecuentes y problemas

**¿Necesito una cuenta de Factutronic?**
Sí. El plugin es gratuito, pero las facturas las emite Factutronic, que es un servicio de pago.

**¿Necesito mi certificado electrónico?**
Ni en el plugin ni en Factutronic. Solo lo usas una vez, en la AEAT, para dar el apoderamiento IZ860.

**¿Puedo probarlo sin emitir facturas reales?**
Sí: usa una clave de API que empiece por `ft_test_`. Sus facturas se numeran y tienen su PDF, pero nunca llegan a la Administración tributaria. Cuando empieces de verdad, cambia la clave en los ajustes.

**¿Qué límite de facturas simplificadas elijo?**
400 € en general; 3.000 € si tu actividad es una de las del art. 4.2 del RD 1619/2012, como la venta al por menor a consumidores. El plugin empieza en 3.000 €, así que cámbialo a 400 € si tu actividad no está en esa lista. Si dudas, pregúntale a tu asesor.

**Un cliente quiere factura completa y me ha dado su NIF después de pagar.**
Si la factura aún no se ha emitido, añade el NIF a la dirección de facturación del pedido y emítela. Si ya se emitió, la simplificada se queda como está; la ley permite sustituirla por una completa, pero el plugin no lo hace: consúltalo con Factutronic.

**¿Puedo anular una factura?**
Una factura emitida sigue siendo válida. Para devolver dinero, haz un reembolso en WooCommerce: emite la factura rectificativa.

**Un pedido no tiene factura y el recuadro dice «Todavía sin factura.».**
Comprueba que el plugin está configurado (clave de API, emisor y serie de facturas), cuándo se emiten las facturas (**Emitir la factura**) y en qué estado está el pedido: un pedido por transferencia **En espera** todavía no está pagado. Los pedidos pagados antes de configurar el plugin no se facturan hasta que pasan a otro estado que emita la factura: emítela con **Emitir factura con Factutronic**.

**Las facturas se quedan mucho tiempo «Pendiente de la Administración tributaria».**
Lo normal es que aún no hayas dado el apoderamiento IZ860: Factutronic retiene los registros hasta que lo declares. Mira el recuadro del emisor en los ajustes. Sin HTTPS, ten en cuenta además que el estado solo se actualiza cada 15 minutos.

**Mis emisores o mis series no salen en las listas.**
Revisa la clave de API y guarda los ajustes: al guardar se vuelven a leer las listas. Si el recuadro del emisor dice «Factutronic no ha respondido», a continuación viene el motivo.

**El cliente no ha recibido el correo con la factura.**
Mira las notas del pedido: si no se pudo obtener el PDF, hay una nota. Comprueba que el correo «Factura de Factutronic» está activado en **WooCommerce → Ajustes → Correos electrónicos** y que tu web envía correos (los demás de WooCommerce). El cliente siempre puede descargarla desde Mi cuenta.

**¿Funciona en Bizkaia o en Navarra?**
Todavía no. Los emisores de Bizkaia (TicketBAI a través de Batuz y el LROE) y de Navarra no están admitidos en esta versión del plugin.

**¿Admite ventas OSS (IVA de otros países de la UE)?**
Todavía no: un pedido con una tarifa extranjera queda marcado y no se factura.

**¿Funciona con las tablas de pedidos de WooCommerce (HPOS) y con la página de finalizar compra de bloques?**
Sí, con las dos, y también con las opciones clásicas.

**¿Qué pasa si desactivo o borro el plugin?**
Las facturas ya emitidas siguen en Factutronic, y en la Administración tributaria, tal cual. Desactivarlo solo impide que se emitan otras nuevas.

## Para desarrolladores: hooks y plantillas

- `factutronic_invoice_request` (filtro): la petición que se envía a Factutronic para emitir la factura de un pedido, y el pedido. Sirve para cambiar la descripción, las líneas o sus exenciones.
- `factutronic_rectification_request` (filtro): la petición de una factura rectificativa, con el reembolso y el pedido.
- `factutronic_invoice_ready` (acción): se dispara con el id del pedido o del reembolso cuando el PDF de su factura está disponible. De ella cuelga el correo al cliente.
- La plantilla del correo se puede sustituir desde el tema, en `woocommerce/emails/factutronic-customer-invoice.php` y `woocommerce/emails/plain/factutronic-customer-invoice.php`.

La factura de cada pedido se guarda en sus metadatos: `_factutronic_state` (vacío, `pending`, `issued` o `error`), `_factutronic_invoice` (un resumen: id, número, tipo, estado, CSV, dirección del QR...) y `_factutronic_error`. Los reembolsos guardan las mismas claves.
