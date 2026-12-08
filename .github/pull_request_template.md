## Título

Use Conventional Commits con un máximo de 50 caracteres. Ejemplo: `feat(subjects): asigna materias (HU-006)`.

> Quien hace el merge debe conservar ese formato en el título del squash.

## HU y resumen

- **HU / RNF acreditado, cuando corresponda:**
- **Qué cambia y por qué:**

## Checklist

- [ ] Commits en Conventional Commits, en imperativo español, en minúsculas salvo siglas y nombres propios, con títulos de hasta 50 caracteres y sin punto final. Cuando corresponda, el cuerpo indica `Refs: HU-XXX` o `Refs: RNF-XX` con el identificador acreditado.
- [ ] Rama actualizada sobre su base según la [convención de ramas](../docs/standards/git-branches.md).
- [ ] Suite completa del backend en la base aislada `sciem_test`, Vitest y `npm run build` pasando. Conteos: backend ___ pruebas, Vitest ___ pruebas.
- [ ] Criterios de aceptación de la HU cubiertos (criterio → test):
  - criterio 1 → `test_...`
- [ ] ¿Migraciones nuevas? Enumérelas e indique la validación en PostgreSQL local. En producción se aplican conforme al [procedimiento autorizado de despliegue institucional en Webtis](../deployment/docker/PRODUCCION.md#perfil-institucional-webtis).
  - ninguna
- [ ] ¿Dependencias nuevas? Indicar si hace falta `npm ci` o `composer install`:
  - ninguna
- [ ] Componentes de UI solo en `components/ui` (shadcn), con tokens de diseño y sin colores hex.
- [ ] Sin `.env`, credenciales, `node_modules` ni `vendor`.
- [ ] Ids de datos de prueba agregados en `TestDataIds` sin colisiones.
