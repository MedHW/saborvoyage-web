# Marcar como cobrado un trayecto ya hecho

**Qué pasaba.** En la ficha de una reserva, la pregunta «Déjà gérée par un tiers : comment a-t-elle été encaissée ?» (dentro de «Plus») respondía «Un chauffeur a déjà commencé ce service» cuando el chófer ya había salido o terminado. Así no se podía anotar el cobro de un trayecto ya hecho.

**Qué se hizo.**
- Ese botón sirve para pasar un servicio a un tercero, y eso sigue bloqueado si el chófer ya empezó (protege al chófer y el registro del servicio).
- Pero ahora, si el servicio ya empezó o terminó, elegir efectivo, tarjeta o transferencia **sí anota el cobro**, sin tocar al chófer ni el servicio. Elegir «el tercero se queda el dinero» o «aún sin cobrar» se rechaza con un mensaje que manda a «Encaisser».
- Con el servicio ya empezado o terminado, la pregunta del tercero ya no aparece en la ficha: queda solo «Encaisser», que es el camino normal.
- Camino que ya funcionaba sin cambios: ficha de la reserva > «Encaisser» > forma de cobro.

**Cuentas.** El cobro pasa por la misma función de siempre, así que cuenta una sola vez (una segunda vez se rechaza). Si el chófer ya había declarado el cobro, la declaración no suma dinero a las cuentas: solo cuenta lo marcado en la reserva. Reservas externas: sin cambios (siguen en su propia cuenta).

**Permisos.** El cobro de un servicio ya empezado o terminado lo anotan solo dirección y gestor (como «Encaisser»). El rol «gestión» no puede: sigue con lo que ya tenía (la pregunta del tercero en servicios sin empezar). Recepción, lectura y sin acceso: «prohibido». Se comprueba en el servidor.

**Cómo se comprobó.** Prueba automática por rol (`admin/tests/quote_test.php`): servicio en curso y terminado, cada rol, cobro una sola vez, servicio y chófer intactos.

**Cómo deshacer.** Revertir este cambio (3 archivos). Los datos de ninguna reserva se tocaron.

**Pendiente.** Mohamed marca él mismo el trayecto del 27/12 con «Encaisser».
