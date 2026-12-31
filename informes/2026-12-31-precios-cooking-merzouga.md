# Precios definitivos: cooking class y Merzouga

**Fecha:** 31-12-2026 · **Pedido por:** Mohamed

## Qué se hizo
- Cooking class: 500 MAD por persona, máximo 12 personas.
- Merzouga: 1 800 MAD por persona, con oferta flash a 1 400 MAD hasta el 6 de enero a las 23:59 (hora de Marruecos), para reservar y para hacer la excursión hasta esa fecha.
- Merzouga: la ficha enseña lo incluido (transporte, chófer-guía, dos noches, cenas y desayunos, dromedario, amanecer) y lo no incluido (almuerzos, bebidas, propinas).

## Contenido en la base de datos (apuntar para deshacer)
| Pantalla del admin | Antes | Después | Entorno |
|---|---|---|---|
| Contenu > Excursions > Cooking class, precio | 400 MAD, sin máximo | 500 MAD, máximo 12 | web real y essai |
| Contenu > Excursions > Merzouga, precio | 2 200 MAD | 1 800 MAD | web real y essai |
| Merzouga, «Compris» | frase corta | 6 líneas | web real y essai |
| Merzouga, «Non compris» | vacío | Déjeuners, Boissons, Pourboires | web real y essai |
| Offres flash > Merzouga (nueva) | no existía | 1 400 MAD fijo, hasta 06-01-2027 23:59 | web real y essai |

## Cómo se comprobó
Prueba nueva `exc_prices_test.php`: 2 personas en Merzouga pagan 2 800 MAD con la oferta; 2 en la cooking class pagan 1 000 MAD.

## Cómo deshacerlo
Cambiar los valores en las mismas pantallas; desactivar la oferta en Offres flash.

## Pendiente
- Lo incluido y lo no incluido de Merzouga es una suposición habitual: Mohamed o Badr deben confirmarlo.
- La hora de la cooking class sigue sin decirse.
- Fotos de Merzouga y cooking class son de Flickr (CC), a sustituir por fotos propias.
