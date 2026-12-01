-- =============================================================================
-- SCIEM - Datos de catalogo requeridos
-- Se ejecuta despues de sciem_creacion.sql. Se puede repetir sin duplicar filas.
-- =============================================================================

-- periodo
INSERT INTO public.periodo (codigo, nombre)
SELECT v.*
FROM (VALUES
    (0, 'Anual'),
    (1, 'Semestre 1'),
    (2, 'Semestre 2'),
    (3, 'Verano'),
    (4, 'Invierno')
) AS v (codigo, nombre)
WHERE NOT EXISTS (
    SELECT 1 FROM public.periodo t WHERE t.codigo = v.codigo
);

-- rol
INSERT INTO public.rol (nombre_rol, descripcion)
SELECT v.*
FROM (VALUES
    ('Auxiliar temporal', 'Ayuda en la puerta de un solo examen, hasta el final del día del examen.')
) AS v (nombre_rol, descripcion)
WHERE NOT EXISTS (
    SELECT 1 FROM public.rol t WHERE t.nombre_rol = v.nombre_rol
);

-- accion
INSERT INTO public.accion (operacion, tipo_operacion, descripcion)
SELECT v.*
FROM (VALUES
    ('RECTIFICAR_REGISTRO', 'UPDATE', 'Rectificación de un registro de la Central de Riesgo'),
    ('INVITAR_COLABORADOR', 'INSERT', 'Invitación de un docente colaborador a un examen'),
    ('SOLICITAR_RECTIFICACION', 'INSERT', 'Solicitud de rectificación de un registro de la Central de Riesgo'),
    ('ACEPTAR_RECTIFICACION', 'UPDATE', 'Aceptación de una solicitud de rectificación por el docente'),
    ('RECHAZAR_RECTIFICACION', 'UPDATE', 'Rechazo de una solicitud de rectificación por el docente'),
    ('RECTIFICAR_SIN_CONFIRMACION', 'UPDATE', 'Rectificación de un registro sin confirmación por docente inactivo'),
    ('CREAR_AUXILIAR_TEMPORAL', 'INSERT', 'Creación de un auxiliar temporal de examen'),
    ('REGENERAR_CLAVE_AUXILIAR_TEMPORAL', 'UPDATE', 'Regeneración de la contraseña de un auxiliar temporal'),
    ('DESACTIVAR_AUXILIAR_TEMPORAL', 'UPDATE', 'Desactivación de un auxiliar temporal antes de su vencimiento'),
    ('VENCER_AUXILIAR_TEMPORAL', 'UPDATE', 'Vencimiento de un auxiliar temporal al terminar el día del examen')
) AS v (operacion, tipo_operacion, descripcion)
WHERE NOT EXISTS (
    SELECT 1 FROM public.accion t WHERE t.operacion = v.operacion
);
