# SCIEM · Avisos de terceros

Sistema de Control de Ingreso a Exámenes Masivos de Corvus Code S.R.L., preparado para la Universidad Mayor de San Simón.
Este inventario acompaña al código fuente entregado al Departamento de Informática y Sistemas. Incluye las referencias
necesarias para conservar los avisos si se distribuyen otros artefactos del proyecto.

**Base de verificación:** `release/v1.0.0` en `1a306c92` y la referencia institucional `origin/main` en `9a02b076`.
El 7 de diciembre de 2026, los siete integrantes de Corvus Code S.R.L. aprobaron por unanimidad la distribución del
código propio de SCIEM bajo la licencia MIT. La constancia de aprobación se conserva internamente. Los componentes
de terceros conservan sus licencias y avisos de origen.

## Alcance de la entrega de código fuente

El código propio comprende las implementaciones, pruebas, documentación y configuraciones elaboradas para SCIEM.
El paquete fuente lleva el código versionado, los manifiestos, los lockfiles y los recursos autorizados para esa entrega.
Las primitivas de interfaz incorporadas al repositorio llevan el aviso de shadcn/ui reproducido más abajo.

Una referencia en un manifiesto identifica una dependencia que se obtiene al instalar o construir. Al distribuir
dependencias instaladas, un frontend compilado o una imagen Docker, el inventario debe corresponder al contenido
efectivo de ese artefacto. Cada copia redistribuida debe ir acompañada de los avisos, textos y demás materiales que
exija la licencia aplicable.

### Materiales excluidos de la licencia MIT

La [licencia MIT](LICENSE) se aplica al código propio de SCIEM. Quedan expresamente excluidos de su alcance:

- Los logotipos de Corvus Code S.R.L.
- Los logotipos y la identidad gráfica de SCIEM, incluido Berto.
- Los nombres, logotipos y símbolos institucionales de la UMSS.
- Las fuentes Inter y Poppins, sujetas a SIL Open Font License 1.1 (OFL-1.1).
- Los demás materiales sujetos a licencias o permisos independientes.

Estas exclusiones conservan las condiciones propias de cada material y las comprobaciones de permisos pendientes
indicadas en [Fuentes tipográficas y recursos gráficos](#fuentes-tipográficas-y-recursos-gráficos).

## Inventario de dependencias

| Ecosistema | Manifiesto | Inventario exacto |
| --- | --- | --- |
| Backend PHP | [composer.json](backend/composer.json) | [composer.lock](backend/composer.lock), con 84 paquetes de producción en `packages` y 37 de desarrollo en `packages-dev`. |
| Frontend | [package.json](frontend/package.json) | [package-lock.json](frontend/package-lock.json), con 660 entradas de paquetes por ruta y versión, incluidas las opcionales. |

Los manifiestos distinguen las dependencias directas de producción y desarrollo. Los lockfiles registran las versiones
resueltas y las licencias declaradas de las dependencias directas y transitivas. Los avisos originales de cada
distribución son la fuente para confirmar titulares, condiciones y componentes incorporados dentro de un paquete.

### Backend

| Material | Licencia verificada y aviso que se debe conservar cuando se redistribuya |
| --- | --- |
| Laravel Framework 8.83.29 | MIT. El aviso identifica a Taylor Otwell. Conservar `laravel/framework/LICENSE.md`. |
| PhpSpreadsheet 1.30.6 | MIT. Conservar `phpoffice/phpspreadsheet/LICENSE`, con el aviso de PhpSpreadsheet Authors, 2019–2026. |
| Adaptador `barryvdh/laravel-dompdf` 2.2.0 | MIT. Conservar su `LICENSE` propio, con aviso de barryvdh. |
| dompdf 2.0.8 | El lock declara `LGPL-2.1` y el paquete incluye `dompdf/dompdf/LICENSE.LGPL`, versión 2.1. La redistribución de la biblioteca o de un artefacto que la incluya debe atender las condiciones aplicables de aviso, fuente de la biblioteca y posibilidad de sustituirla o modificarla. Sus recursos tipográficos tienen avisos propios. |
| HTML Purifier 4.19.1 y `phenx/php-font-lib` 0.5.6 | LGPL-2.1-or-later. Conservar los textos originales y atender las condiciones aplicables al distribuir las bibliotecas. |
| `phenx/php-svg-lib` 0.5.4 | LGPL-3.0-or-later. Conservar su `LICENSE` y atender las condiciones aplicables al distribuir la biblioteca. |
| `nette/schema` 1.2.5 y `nette/utils` 4.0.10 | Sus avisos ofrecen BSD-3-Clause, GPL-2.0-only o GPL-3.0-only como alternativas. Conservar los avisos originales. |
| `phpoption/phpoption` 1.10.0 | Apache-2.0. Conservar el texto de la licencia y los avisos aplicables. |

Conservar también los avisos de código incorporado que acompañan a las dependencias transitivas. Por ejemplo,
`league/commonmark` 2.10.1 atribuye código derivado en su `LICENSE` y `masterminds/html5` 2.12.0 incluye el aviso de
HTML5Lib en `LICENSE.txt`. Queda pendiente cotejar la atribución del código de arranque derivado de la plantilla Laravel
que permanece en el repositorio.

### Frontend

| Material | Licencia verificada y aviso que se debe conservar cuando se redistribuya |
| --- | --- |
| React y React DOM 18.3.1 | MIT. Conservar los `LICENSE` respectivos, con aviso de Facebook, Inc. y sus afiliadas, al distribuir el JavaScript que incluye estas bibliotecas. |
| Radix UI 1.6.7 | MIT. Conservar `radix-ui/LICENSE`, con aviso de WorkOS, y los avisos de los paquetes Radix que entren en la compilación. |
| Lucide React 1.45.0 | El `LICENSE` incluye ISC para Lucide Icons and Contributors y MIT para los iconos derivados de Feather, con aviso de Cole Bemis. Conservar completo el archivo original, incluida su lista de iconos. |
| `class-variance-authority` 0.7.1 | Apache-2.0. Conservar su `LICENSE`, con aviso de Joe Bell, y los avisos que correspondan al material incluido. |
| Tailwind CSS 4.3.3 y `tw-animate-css` 1.4.0 | MIT. Conservar los avisos de Tailwind Labs, Inc. y Wombosvideo, respectivamente, cuando se redistribuyan sus componentes. |

Las herramientas de desarrollo y compilación tienen inventario separado en los lockfiles. La auditoría identificó
TypeScript 5.7.3 bajo Apache-2.0, Lightning CSS 1.32.0 y sus binarios opcionales bajo MPL-2.0, y `caniuse-lite`
1.0.30001810 bajo CC-BY-4.0. Si se incluyen esas herramientas, sus binarios o sus datos, aplicar las condiciones de
redistribución correspondientes, incluidas las de fuente cubierta por MPL y las de atribución de los datos CC-BY.

## Código de interfaz incorporado · shadcn/ui

SCIEM usa [primitivas de interfaz](frontend/src/components/ui/) incorporadas y adaptadas a partir de shadcn/ui. La
[configuración del proyecto](frontend/components.json) indica el estilo `radix-nova`. La CLI instalada que se verificó
es `shadcn` 4.21.0. Queda pendiente identificar la revisión de origen de cada primitiva. El aviso siguiente se reproduce
del archivo original `LICENSE.md` de shadcn. Debe acompañar a las copias del material incorporado. El
[CSS de la aplicación](frontend/src/index.css) también importa `shadcn/tailwind.css`.

```text
MIT License

Copyright (c) 2023 shadcn

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

## Fuentes tipográficas y recursos gráficos

- **Inter Variable**, `@fontsource-variable/inter` 5.1.1, fuente `v18` según sus metadatos. **OFL-1.1**. Conservar su
  `LICENSE` con el aviso de The Inter Project Authors, 2016, al distribuir los archivos de fuente.
- **Poppins**, `@fontsource/poppins` 5.1.1, fuente `v22` según sus metadatos. **OFL-1.1**. Conservar su `LICENSE`
  con el aviso de The Poppins Project Authors, 2020, al distribuir los archivos de fuente. El
  [kit de marca](docs/branding/logo/README.md#tipografía) documenta el uso de contornos de Poppins 700 en el logotipo.
- **Fuentes y métricas de dompdf.** Los archivos TTF inspeccionados identifican DejaVu 2.37. Conservar los avisos y
  condiciones de Bitstream Vera, los de Tavmjong Bah para los glifos Arev que correspondan y la atribución de los
  cambios de DejaVu al dominio público. Las métricas AFM incluyen avisos de Adobe Systems. Si se distribuyen, deben
  permanecer acompañadas por el `lib/fonts/mustRead.html` original de dompdf.
- **Identidad visual.** Los archivos de marca de SCIEM, incluido Berto, tienen un alcance de uso pendiente de
  confirmación. El [logotipo de la UMSS](frontend/src/assets/logos/umss-teal.png), utilizado en el frontend, requiere
  comprobar su permiso de redistribución por separado.
- **Fotografía de prueba.** El equipo confirmó que [`estudiante-9501.jpg`](frontend/public/fotos-prueba/estudiante-9501.jpg)
  es ficticia y el seeder de grupos de prueba la referencia. Su procedencia y su permiso para publicación quedan
  pendientes de confirmación.

## Herramientas e infraestructura

El [Dockerfile de aplicación](deployment/docker/apache/Dockerfile) incluye Composer, instala las dependencias PHP
de producción y copia el frontend compilado. Node.js y npm se usan en la etapa de compilación. Los avisos de la imagen
final se determinan a partir de los paquetes y binarios presentes en esa imagen.

| Componente | Licencia y alcance |
| --- | --- |
| PHP 8.0.30 y phpredis 6.0.2 | PHP-3.01. Conservar los avisos de cada distribución y el reconocimiento indicado en la licencia al redistribuir los binarios. |
| Apache HTTP Server 2.4.62 | Apache-2.0. Conservar `LICENSE`, `NOTICE` y los avisos aplicables del empaquetado Debian. |
| PostgreSQL 15.0 y cliente institucional de familia 18 | Licencia PostgreSQL. Conservar el `COPYRIGHT` de la versión redistribuida, con los avisos correspondientes del PostgreSQL Global Development Group y The Regents of the University of California. El servidor institucional se administra externamente. |
| Node.js 22.23.2 y npm 10.9.8 | El núcleo de Node.js usa MIT y npm usa Artistic-2.0. Ambas distribuciones contienen avisos adicionales de terceros. Conservar sus archivos completos si se distribuyen las herramientas. |
| Composer 2.9.6 | MIT. Conservar el aviso de Nils Adermann y Jordi Boggiano y los avisos de los componentes incluidos si se redistribuye el ejecutable. |

### Redis 7.4.3 y servicios externos

Los [manifiestos de Compose](docker-compose.yml) y la [configuración de desarrollo](deployment/docker/docker-compose.dev.yml)
referencian Redis para la infraestructura de SCIEM. Redis **7.4.3** está disponible bajo **Redis Source Available License
v2 (RSALv2) o Server Side Public License v1 (SSPLv1)**, a elección conforme a su distribución oficial. Su
[texto de licencia exacto](https://github.com/redis/redis/blob/7.4.3/LICENSE.txt) contiene las condiciones aplicables a
copias redistribuidas y a la prestación de su funcionalidad como servicio. Si se distribuye una imagen de Redis,
conservar sus avisos originales y revisar las obligaciones de la opción elegida. La evaluación de conformidad con el
PETIS-2026 queda pendiente de una decisión institucional.

El SMTP y la infraestructura institucional, incluido el servidor PostgreSQL de Webtis, se utilizan como servicios
externos. Sus condiciones de uso se revisan según el proveedor y el despliegue. El inventario de un paquete o imagen
registra los componentes efectivamente trasladados al destinatario.

### Alternativas libres a Redis 7.4.3

[Valkey](https://github.com/valkey-io/valkey/blob/unstable/COPYING) se distribuye bajo **BSD-3-Clause**.
[Redis 8](https://redis.io/legal/licenses/) ofrece **AGPLv3** como opción junto con RSALv2 y SSPLv1.
Ambas son alternativas para una evaluación posterior. El entorno de esta entrega conserva Redis 7.4.3 bajo las
opciones indicadas arriba.

La configuración institucional verificada en [`origin/main:docker-compose.yml`](https://github.com/Corvus-Code-SRL/Sistema-de-Control-de-Ingreso-a-Examenes-Masivos/blob/9a02b07624efe021f0a06d14d78962fa390afea0/docker-compose.yml#L28-L42)
declara el servicio `corvus-redis` con:

- Imagen `${REDIS_IMAGE:-redis:7.4.3}`. El valor predeterminado es `redis:7.4.3` cuando `REDIS_IMAGE` está sin definir o vacía.
- Arranque mediante `redis-server --appendonly yes`.
- Comprobación de salud mediante `redis-cli ping`, cada 10 segundos, con un tiempo límite de 3 segundos y 10 intentos.
- Volumen persistente `redis_data` montado en `/data`.

Compose admite seleccionar otra imagen mediante `REDIS_IMAGE`. Es posible plantear la sustitución en la configuración
institucional sin editar el código de la aplicación, siempre que el cliente configurado y el nuevo servicio resulten
compatibles. Cambiar solo la variable requiere que la imagen proporcione `redis-server` y `redis-cli` o alias
equivalentes. Si usa otros ejecutables, haría falta ajustar el arranque y el healthcheck en el despliegue institucional.

Antes de una eventual sustitución, verificar en un entorno aislado:

- El arranque, el healthcheck y la secuencia de `corvus-init`. Comprobar conectividad desde Laravel con el cliente
  configurado, incluidos host, puerto, autenticación y prefijo de claves.
- La caché, las expiraciones, los bloqueos, los limitadores de solicitudes y los snapshots del control de ingreso,
  incluida su limpieza. Verificar también las sesiones y las colas si el entorno las configura para usar este servicio.
- La persistencia AOF y la recuperación tras reiniciar. La [guía de migración de Valkey](https://valkey.io/topics/migration/)
  indica que los archivos de datos generados por Redis Community Edition 7.4 y posteriores no son compatibles.
  Verificar la estrategia de migración o reinicialización y la reversión en un volumen separado antes de intervenir
  el volumen institucional.

## Avisos por artefacto

| Artefacto | Material y avisos que le corresponden |
| --- | --- |
| **Código fuente** | Este documento, el texto de shadcn/ui para el código incorporado, los manifiestos y lockfiles, y los recursos cuyo permiso se haya confirmado. |
| **Frontend compilado** | Avisos y textos originales del JavaScript, CSS y fuentes realmente incluidos. El resultado local inspeccionado en la auditoría contenía archivos de fuente y comentarios legales. La comprobación debe repetirse sobre el compilado que se entregue. |
| **Dependencias instaladas o imagen Docker** | Avisos originales de cada paquete y binario presente, incluidos los avisos adicionales de componentes incorporados, condiciones de fuente correspondiente cuando apliquen y documentación propia de las imágenes base. Cotejar versión, plataforma y digest del artefacto definitivo. |

Si se prepara una distribución compilada, los textos de las fuentes y de las bibliotecas del bundle deben quedar
accesibles junto a esa distribución. Si se entrega una imagen, conservar los archivos originales de Composer, dompdf
y sus métricas, así como los avisos de los paquetes del sistema. El [Dockerfile actual](deployment/docker/apache/Dockerfile)
copia el backend y el compilado web. La presencia de este documento en la raíz del código fuente no acredita que
acompañe a esos artefactos.

### Verificaciones pendientes

- Identificar los avisos completos de `react-remove-scroll-bar` 2.3.8 y `stackback` 0.0.2 si se redistribuyen esas
  copias. Sus publicaciones declaran MIT y la instalación local no traía un aviso completo en la raíz.
- Cotejar los avisos de los binarios de plataforma que falten en el artefacto de entrega. La auditoría comprobó los
  textos de origen de esbuild 0.25.12, Rollup 4.63.2 y saxes 6.0.0. El
  [mantenedor de `eastasianwidth`](https://github.com/komagata/eastasianwidth/blob/master/LICENSE-NOTES.md)
  documenta el aviso omitido en el paquete 0.2.0.
- Confirmar los permisos de los recursos gráficos, el contenido de la imagen final y el alcance institucional de
  Redis.
