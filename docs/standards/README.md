# Estándares de desarrollo de SCIEM

Estas guías reúnen las convenciones versionadas de Corvus Code S.R.L. para incorporar desarrolladores, mantener SCIEM y transferir su código fuente al equipo técnico de la UMSS. Se pueden aplicar directamente al trabajar con el repositorio.

| Si va a… | Consulte |
| --- | --- |
| Preparar el entorno, ubicar un cambio o revisar un PR | [Guía de desarrollo y mantenimiento](development-guidelines.md) |
| Cambiar la API, una validación, un servicio o un modelo | [Estilo de código backend](code-style-backend.md) |
| Cambiar una página, un hook o una primitiva de interfaz | [Estilo de código frontend](code-style-frontend.md) |
| Abrir una rama o preparar una integración | [Convención de ramas](git-branches.md) |
| Dividir un cambio y redactar sus mensajes | [Convención de commits](git-commits.md) |

Para preparar una instalación, consulte el [README principal](../../README.md#instalación-y-ejecución-local) y los perfiles de [desarrollo con Docker](../../deployment/docker/README.md) y [despliegue](../../deployment/docker/PRODUCCION.md). Los [contratos de API](../api/) y la [documentación de diseño](../design/) detallan comportamientos y especificaciones que estas guías referencian. La sección de [entregables](../../README.md#entregables) orienta sobre los manuales y el resto de la documentación de transferencia.

## Procedencia

Cada guía identifica sus fuentes. La consolidación parte de los estándares versionados y de las convenciones ya documentadas en la arquitectura, el diseño y el README de SCIEM. Las rutas de las fuentes originales se indican para mantener la trazabilidad de la auditoría. Una regla nueva o una decisión pendiente requiere acuerdo del equipo.
