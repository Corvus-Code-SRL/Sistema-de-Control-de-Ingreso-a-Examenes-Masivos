# Automatización anual de periodos

El catálogo `periodo` conserva sus cinco tipos institucionales. La creación automática incluye solo los
semestres 1 y 2; Verano (3), Invierno (4) y Anual (0) no se generan automáticamente.

La automatización prepara de forma idempotente las gestiones del año actual y del siguiente, con sus
periodos 1 y 2. Las fechas quedan vacías y la vigencia existente no se modifica. No se copian ofertas
académicas ni se inventan fechas.

## Activar la opción

La opción está apagada por defecto. En el `.env` del backend, cambiar:

```dotenv
SCIEM_PERIODO_AUTOMATICO=true
```

Después de cambiar la variable, reconstruir la configuración cacheada si se usa `config:cache`. El
Scheduler ejecuta `sciem:automatizar-periodos` cada día a las 00:05, en `SCIEM_ZONA_HORARIA`. El
servidor debe ejecutar `schedule:run` por cron cada minuto o mantener `schedule:work` activo.

También se puede ejecutar manualmente:

```bash
php artisan sciem:automatizar-periodos
```

En la inicialización (`php artisan db:seed`), `AcademicPeriodSeeder` aplica la misma lógica si la opción
está habilitada. No se necesita una migración ni configurar Docker aparte de pasar la variable de
entorno al servicio `app`/`scheduler`.

El comando también marca como vigente el semestre que corresponde al mes: periodo 1 entre enero y junio,
y periodo 2 entre julio y diciembre. Cambia la fila `gestion_periodo.vigente` dentro de una transacción.
