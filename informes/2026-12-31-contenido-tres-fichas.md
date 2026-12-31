# Contenido de las fichas: Les Trois Vallées, cooking class y Merzouga

**Fecha:** 31-12-2026 · **Pedido por:** Mohamed («falta contenido descriptivo, qué está incluido»)

## Qué se hizo
- Les Trois Vallées: presentación nueva, puntos fuertes, 5 etapas con una frase concreta, lo no incluido y qué llevar.
- Cooking class: presentación, lo incluido en tres líneas, qué llevar y «máximo 12 personas».
- Merzouga: presentación y qué llevar, más dos avisos útiles.
- Los textos de puntos fuertes, qué llevar y bon à savoir ahora se traducen a los 9 idiomas (antes salían siempre en francés).

## Contenido en la base de datos
Pantalla: Contenu > Excursions > cada ficha. Solo se cambia un campo si está vacío o conserva el texto de partida; lo escrito por el equipo no se toca. Antes: presentación corta, itinerario de una línea por etapa, sin «no compris» ni «à emporter». Después: los textos nuevos. Entorno: web real y essai (migración única).

## Cómo se comprobó
Prueba `exc_content_test.php` (incluye que no pisa textos del equipo), `tests/lang.test.js`.

## Cómo deshacerlo
Editar los campos en la misma pantalla.

## Suposiciones que Mohamed debe confirmar
- Trois Vallées: almuerzo a la orilla del río (viene de las fotos y de Ourika); almuerzo, bebidas y propinas NO incluidos; transporte, chófer y guía incluidos (como las otras excursiones); salida 8 h y vuelta 17 h; recogida en hotel o riad. Nombres de las tres valles: no se escriben.
- Cooking class: sin hora ni recogida; «máximo 12» es lo que dijo Mohamed.
- Merzouga: almuerzos, bebidas y propinas no incluidos; qué llevar y noches frescas son lo habitual.
