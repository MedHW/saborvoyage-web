# Refuerzo de seguridad (archivos y acceso de pruebas)

- **Fecha:** 2027-01-01
- **Quién:** Mohamed con Claude
- **Entorno:** web real (sin cambios en el admin)

## Qué se ha hecho
Se cierra por URL una lista más amplia de archivos que nunca deben verse desde la web (copias, bases de datos, configuraciones, scripts) y la carpeta de la app nativa. Se limita el número de intentos en el acceso al entorno de pruebas.

## Por qué
Mohamed pidió reforzar la seguridad. Son dos huecos pequeños que quedaban del informe del 24-dic.

## Cambios de contenido (fotos, textos y precios)
Ninguno.

## Cómo se ha comprobado
Revisión del código y sintaxis PHP. La prueba de permisos por rol tarda más de dos minutos y no había terminado al enviar esto.

## Cómo deshacerlo
Revertir el PR.

## Pendiente
Cloudflare, doble verificación en las cuentas y copias externas (son de Mohamed).
