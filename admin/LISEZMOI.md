# admin.saborvoyage.com (PHP + MySQL)

- `index.php` router; `install.php` instalador de una sola vez; `src/` codigo; `assets/` panel.
- `config.local.php` (claves de la base) lo crea el instalador EN EL SERVIDOR; esta en .gitignore. La contrasena de los usuarios solo existe como hash en la base de datos.
- API publica: `/api/catalogue` (solo lectura, sin URLs privadas de iCal). API privada: `/api/doc/{kind}/{id}`, `/api/upload`.
- Fotos subidas: `uploads/` (fuera de git, sobrevive a los despliegues).
- Prueba local: `php -S 127.0.0.1:8099` con un router que mande todo a index.php; en el instalador, servidor `sqlite`.
