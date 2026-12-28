# Guesser como botón propio en la app

- **Fecha:** 2026-12-28
- **Quién:** Mohamed, con Claude
- **Entorno:** essai (el código llega también a la web real, pero allí el botón queda apagado)

## Qué se ha hecho
Guesser deja de estar solo dentro del menú de Admin. Ahora es un botón más en la barra de abajo de la app, entre Conductores y Admin. Se ve con el mismo diseño, en claro y en oscuro, y en el idioma de la app. En el admin sigue disponible en Gestion > Guesser.

## Por qué
Mohamed pidió que Guesser fuera «un botón más» de la app y no una entrada escondida en Admin.

## Dónde aparece
Solo en el entorno de pruebas (la app amarilla SV TEST y calendar-essai). En la app definitiva no sale el botón y el servidor no entrega los datos. Lo decidió Mohamed el 28 de diciembre; para llevarlo a la app real hay que quitar esa condición en un cambio aparte.

## Quién lo ve
Solo la propiedad (las cuentas de Mohamed y Badr). Recepción, dirección que no es propietaria, coordinación y chóferes no ven el botón, y el servidor les niega los datos aunque los pidan a mano.

## Cambios de contenido (fotos, textos y precios)
Ninguno.

## Cómo se ha comprobado
Pruebas automáticas de accesos (`admin/tests/perms_test.php`, 939 comprobaciones): por cada tipo de cuenta, si sale el botón, si recibe los datos y si puede crear un evento. Además, en un navegador con tamaño de móvil: la propiedad abre Guesser, añade y borra un evento; recepción y coordinación no tienen el botón. No se ha probado en un teléfono real.

## Cómo deshacerlo
Revertir el PR. Guesser seguiría en el menú del admin.

## Pendiente
- La app amarilla instalada necesita un paquete nuevo para mostrar el botón; en el navegador se ve sin instalar nada.
- Con seis botones la barra queda justa en español («Calendario» y «Conductores» casi se tocan). Hay otros cambios de la barra en marcha: conviene decidirlo junto.
- En árabe los textos de Guesser salen en francés.
