# Página «Équipe» con los guías-chóferes

- **Fecha:** 2027-01-01
- **Quién:** Badr con Claude
- **Entorno:** web real (al fusionar). Probado antes en una copia local, con personas inventadas.

## Qué se ha hecho
La web tiene una página nueva, «Équipe» (/equipe), con una ficha por persona: foto, nombre, edad, banderas de los idiomas que habla y nivel de guía-chófer (Diamante, Oro, Plata, Bronce o ninguno). El enlace está en el menú, justo antes de «Contact». En el móvil, donde no hay menú arriba, se llega por un recuadro al final de la portada y por un enlace en el pie.

Las fichas se rellenan en el admin: Bureau › Le site › Contenu du site › «Page Équipe». Allí se sube la foto, se cambia el orden y se puede ocultar a una persona. Mientras no haya ninguna ficha visible, el enlace y el recuadro no aparecen.

## Por qué
Lo pidió Badr: presentar al equipo (de 10 a 15 personas) y que el cliente vea qué idiomas habla cada chófer. Badr eligió el diseño «Portraits» entre tres propuestas.

## Cambios de contenido (fotos, textos y precios)
Ninguno. Las fotos y los datos del equipo los añadirá Badr en el admin; no están en GitHub.

## Cómo se ha comprobado
- Fichas creadas, ordenadas, ocultadas y reabiertas en el admin, en ordenador y en móvil.
- Página vista en ordenador, tableta y móvil, y en los nueve idiomas. En algunas anchuras de ordenador pequeñas (900-1023 y 1280-1399 px) el icono de WhatsApp de la cabecera se oculta para dejar sitio al enlace nuevo; el botón flotante de WhatsApp sigue.
- Permisos comprobados en el servidor con cada rol: escribe la dirección (propietario, y las cuentas antiguas de gestor). Coordination, recepción y cuentas de lectura no pueden crear, cambiar ni borrar; los accesos de la app tampoco. Una persona oculta no llega nunca a la web.
- Pestaña Admin de la app, probada en una copia local con pantalla de móvil y personas ficticias. Propietarios: añaden una ficha con foto y la guardan. Recepción: abre la pestaña Admin, pero no ve «Page Équipe» ni recibe las fichas. Coordinación, chófer y jefe de coches: no tienen la pestaña Admin.
- `perms_test.php` ampliado con estos casos.

## Cómo deshacerlo
Para quitar la página sin tocar el código, basta con ocultar todas las fichas en el admin. Para quitarla del todo, revertir este PR en GitHub.

## Pendiente
- Comprobar en un teléfono real, con la app instalada, que se puede elegir una foto de la galería: la copia local no lo reproduce.
- Badr añade las fichas, con el acuerdo de cada persona para publicar su foto y su edad.
- La edad se escribe a mano: hay que actualizarla cada año.
- Un nativo debería repasar los textos en alemán, ruso, chino, japonés, coreano y árabe.
