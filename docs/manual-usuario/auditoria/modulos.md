# Auditoría: funciones por módulo

Insumo del manual, no es el manual. Fuente: `develop` (`f3d75642`). Los textos entre comillas latinas están
copiados de la interfaz tal como aparecen, incluidas sus faltas («validas» sin tilde) y su mezcla de «tú» y
«usted». El manual se escribe en «usted» y copia las etiquetas sin corregirlas.

Capítulos del manual que usa cada sección: **Adm.** = cap. 5 Administrador, **Doc.** = cap. 6 Docente,
**Aux.** = cap. 7 Auxiliar (con la nota del Auxiliar temporal), **Inv.** = cap. 8 Docente invitado,
**Ap. A** = apéndice del registro de identidad del estudiante.

## 1. Cuentas y roles (Adm.)

### 1.1 Registrar cuenta nueva (`/cuentas/nueva`)

- Título «Registrar cuenta nueva». Subtítulo: «Cree la cuenta de una persona con su contraseña temporal y su rol.»
- Asistente de 3 pasos: «Código SIS» → «Datos personales» → «Rol de la cuenta». Para el Docente invitado son 2:
  «Código» → «Datos personales», con el rol fijo.
- **Paso 1, Código SIS**:
  - Campo «Código SIS» \*. Casilla «Registrar sin código SIS (docente invitado)», con la ayuda «Recibe un código
    de acceso que empieza con INV y el rol Docente invitado.».
  - Código del invitado: «Obteniendo código…», luego la nota «Este código de acceso se asignará a la cuenta. Se
    confirma otra vez al registrarla.». Si falla: «No se pudo obtener un código para el docente invitado.»,
    botón «Reintentar».
  - Verificación: «Verificando el código…». Código ocupado: aparece «Ver la cuenta existente». Libre: «El código
    está disponible. Se precargaron los nombres desde el SIS: puede corregirlos en el siguiente paso.». Sin
    respuesta del SIS: «No se pudo consultar el SIS; complete los datos manualmente.».
  - Formato: «Ingrese el código SIS.»; «Los códigos que empiezan con INV los genera el sistema. Use la opción de
    docente invitado.»; «Los códigos que empiezan con TMP son de auxiliares temporales y los genera el sistema.».
  - Por rol: «El código de un auxiliar tiene 9 dígitos y empieza con el año de ingreso (por ejemplo, 202312345), o
    8 dígitos y empieza con 9.»; «El código de un administrador son letras seguidas de dígitos (por ejemplo,
    ADM0001).»; «El código de un docente tiene de 3 a 15 letras o dígitos, sin espacios ni guiones.».
- **Paso 2, Datos personales**: «Nombres» \*, «Apellido paterno» \*, «Apellido materno», «Correo institucional» \*
  («Este correo quedará asociado a la cuenta.») y «Contraseña temporal» \* («Entréguela a la persona: deberá
  cambiarla en su primer ingreso.»; ejemplo «Mínimo 8 caracteres»).
  - Mensajes: «Ingrese los nombres.», «Ingrese el apellido paterno.», «Ingrese el correo institucional.»,
    «Ingrese un correo válido, por ejemplo nombre@umss.edu.», «La contraseña temporal debe tener al menos 8
    caracteres.», «Ya existe una cuenta registrada con este correo institucional.».
- **Paso 3, Rol de la cuenta**: opciones de rol. Botones «Volver», «Continuar sin rol», «Registrar cuenta»
  («Registrando…») y «Siguiente».
- **Resumen final**: Nombre, «Código SIS» o «Código INV», Correo y Rol («Sin rol»). Recordatorio «Entregue la
  contraseña temporal a la persona: deberá cambiarla en su primer ingreso.». Botones «Registrar otra cuenta» e
  «Ir a Modificar rol».
- Otros mensajes: «El código {X} ya fue asignado a otra cuenta. Se usará {Y}: revíselo y registre la cuenta.»;
  «Corrija los campos marcados para registrar la cuenta.»; «No se pudo registrar la cuenta. Intente nuevamente.».
- La consulta al SIS solo precarga nombres para algunos códigos (`ADM0002`, `10611`, `202312345`…). El manual
  describe los dos caminos (precarga o carga manual) sin decir que es una simulación.

### 1.2 Modificar rol (`/cuentas/roles` y `/cuentas/:idUsuario`)

- Lista: subtítulo «Cuentas con su rol activo. Una cuenta sin rol no puede usar las funciones del sistema.».
  Filtros «Buscar por nombre o código» y «Rol activo» («Todos los roles», Administrador, Docente, Auxiliar,
  Invitado, «Sin rol»). Distintivo «Su cuenta». Acción «Modificar rol» o «Asignar rol». Vacíos: «Ninguna cuenta
  coincide» («Limpiar filtros») y «Aún no hay cuentas registradas».
- Detalle: título «Cambio de rol», botón «Volver a Modificar rol». Estado «Activa» o «Deshabilitada». Tarjetas
  «Rol» e «Historial de roles» (el actual con «Vigente»).
  - Sin rol: «Esta cuenta no tiene ningún rol asignado. No puede usar las funciones de SCIEM.».
  - Propia: «No puede cambiar el rol de su propia cuenta. Pídalo a otro administrador.». No existe: «La cuenta no
    existe».
- Modal: «Una cuenta tiene un solo rol a la vez.». Botones «Cancelar» y «Asignar rol» o «Continuar»
  («Procesando…»); luego «Revise el cambio antes de confirmarlo.» con «Volver» y «Cambiar rol».
  - Con grupos o exámenes a cargo: «Al cambiar de rol dejará de poder gestionarlos. Reasígnelos antes o después del
    cambio.». Siempre: «Si tiene una sesión activa, el nuevo rol se aplicará en su siguiente inicio de sesión.».
  - Cuenta deshabilitada: «La cuenta está deshabilitada», «Asignar o cambiar el rol no la habilita. Seguirá sin
    poder ingresar hasta que se habilite.».
  - Al guardar: «Rol actualizado» o «Rol asignado»: «{nombre} ahora tiene el rol {rol}. Rige desde su siguiente
    acceso.».
  - Restricciones: «El rol de docente invitado no se puede cambiar.»; «Las cuentas de auxiliar temporal las
    administra el docente del examen: su rol no se cambia ni se reactivan.».

## 2. Configuración académica (Adm.)

### 2.1 Gestión y período

- Cuatro períodos: `1` Semestre 1, `2` Semestre 2, `3` Verano y `4` Invierno. La interfaz los escribe
  `{código}/{año}` (`2/2026`); el nombre aparece solo como ayuda. El período anual no se usa.
- Un solo período vigente para todo el sistema. En la base local hoy es el **2/2026** (8 de agosto al 31 de
  diciembre de 2026). No hay pantalla para cambiarlo: el manual explica la regla, sin procedimiento.
- Sin período vigente: «No hay un período académico vigente. Contacte al administrador del sistema para que lo
  configure.». Los períodos anteriores son de solo consulta.

### 2.2 Catálogo y asignaciones

- **Catálogo académico** (`/materias/catalogo`): «Materias del catálogo institucional, de solo lectura.».
  Búsqueda «Buscar por código o nombre». Vacíos: «Aún no hay materias registradas», «Ninguna materia coincide».
- «Registrar facultad», «Registrar carrera» y «Registrar materia» aparecen deshabilitadas («Disponible
  próximamente»). El manual las menciona en una nota.
- **Asignar materia a carrera** (`/materias/asignaciones`): «Ofrece materias del catálogo institucional a las
  carreras en un período académico.».
  - «Período académico» y «Filtrar por carrera» («Todas las carreras»). Tarjeta «Asignar materia a una carrera»,
    campos «Carrera» y «Materia», botón «Asignar materia».
  - Confirmación «Confirmar asignación»: «Verifica la carrera, la materia y el período antes de continuar.»,
    botones «Cancelar» y «Confirmar asignación» («Asignando...»). Al terminar: «Materia asignada: {materia} →
    {carrera} ({período})».
  - Otro período: «Este período es de solo consulta. Solo puedes asignar materias en el período vigente
    ({período}).».
- **Desvincular materia de carrera** (`/catalogo/desvincular-materia`): «Quite una materia de la oferta de una
  carrera en el período vigente, o vuelva a ofertarla. Nada se borra.».
  - Filtros «Carrera», «Período», «Buscar» («Nombre o código»). Columnas Código, Materia, Estado (Activo /
    «Desvinculada») y Acción («Desvincular» / «Reactivar»).
  - «¿Desvincular {materia}?»: «No se borra: queda «Desvinculada» y el cambio va a la bitácora.», «Los períodos
    anteriores no cambian.». Botón «Desvincular» («Desvinculando…»). Al terminar: «Materia desvinculada».
  - «¿Reactivar {materia}?», botón «Reactivar» («Reactivando…»). Al terminar: «Materia reactivada».
  - «Las materias que tienen grupos no se pueden desvincular.»: «No se puede desvincular: la materia tiene {n}
    grupos registrados en este período». Período anterior: «Período anterior: solo consulta».

### 2.3 Registrar ambiente (`/ambientes`)

- «Incorpora un nuevo ambiente al catálogo institucional.». Campos «Nombre del ambiente» \* («Ej. Aula 101»,
  máximo 10 caracteres), «Capacidad» \* («Ej. 30») y «Ubicación» \* («Ej. Módulo A, primer piso»).
- Botón «Registrar ambiente» («Registrando...»). Al terminar: «El ambiente "{nombre}" fue registrado
  correctamente.».
- Mensajes: «El nombre del ambiente es obligatorio.», «El nombre del ambiente no puede superar los 10
  caracteres.», «La capacidad es obligatoria.», «La capacidad debe ser un número entero mayor a cero.», «La
  ubicación es obligatoria.», «Ya existe un ambiente registrado con ese nombre.».
- Debajo, la lista de ambientes con su estado Activo o Inactivo.

## 3. Grupos y nóminas (Doc., Inv.)

- **Materias** (`/materias`): «Catálogo institucional. Abra una de sus materias para consultar sus grupos.».
  Distintivos «Mis materias», «Activa», «Inactiva». Acción «Ver grupos» o «Registrar grupo».
- **Grupos de la materia**: botones «Añadir grupo» y «Registrar el primer grupo». Avisos «Usted no tiene grupos
  en esta materia» y «Sin grupos registrados».
- **Nuevo grupo**: «Materia y carrera» y «Docente» de solo lectura; «N° de grupo» \* («Ej. 1, 2, A...», «Debe ser
  único dentro de la materia, la carrera, la gestión y el período.»); «Período académico» \* («Por defecto, el
  período vigente. Verifíquelo antes de confirmar.»); «Carreras que atiende el grupo» (puede ser más de una).
  - Botón «Registrar grupo» («Registrando…»). Al terminar: «Grupo {n} registrado», con el acceso «Cargar nómina».
  - Mensajes: «Debe indicarse el número de grupo.», «El número de grupo no puede superar los 5 caracteres.»,
    «Debe seleccionarse un período académico.».
- **Mis grupos** (`/mis-cursos`): «Sus grupos del período vigente en todas las carreras. Abra un grupo para ver su
  nómina, auxiliares y exámenes.». Vacío: «Aún no tiene grupos».
- **Detalle del grupo**: indicadores «Inscritos», «Nómina» («Nómina cargada» / «Sin nómina»), «Período» («Período
  anterior») y «Docente». Tabla «Estudiantes inscritos» (Apellidos, Nombres y, si el grupo atiende varias
  carreras, Carrera), filtro por carrera y «Buscar por nombre o código SIS». Botón «Editar grupo». Ajeno: «Este
  curso no es suyo». Período anterior: «Este grupo pertenece a un período anterior; solo se puede consultar».
- **Editar grupo**: «Solo cambian los datos del grupo.». «Materia de origen» fija, «Período académico». Botón
  «Guardar cambios», luego «Grupo actualizado». Bloqueos: «No se puede editar mientras un examen del grupo está en
  curso» («Podrá editarlo cuando el examen termine.») y «Solo se edita un grupo activo del período vigente.».
- **Exámenes del grupo**: columnas Examen, «Fecha y horario» y Estado; botones «Nuevo examen» y «Ver detalle».
- **Auxiliares del grupo** (solo Doc.): columnas Auxiliar, Código SIS, Incorporación y «Exámenes habilitados».
  Botón «Asignar auxiliar», luego «Auxiliar asignado al grupo».

### 3.1 Cargar nómina de estudiantes (`/cargar-nomina`, Doc. e Inv.)

- «Elija el grupo y suba su lista de estudiantes en CSV o XLSX.». Campo «Grupo» («Aparecen sus grupos activos. Al
  cambiar de grupo, la carga empieza de nuevo.»).
- Tres pasos: «Archivo» → «Previsualización» → «Confirmación».
- **Archivo**: «Archivo de nómina» («Seleccionar archivo» / «Cambiar archivo»); «Carrera de esta nómina»: «Según
  la columna «Carrera» del archivo» o «Todos son de {carrera}»; enlace «Descargar plantilla»; aviso «Ningún
  registro se guarda todavía».
- **Plantilla** `nomina-plantilla.csv` (CSV): columnas `Estudiante,Apellidos,Nombres,Carrera`; ejemplo
  `202400001,PEREZ MAMANI,JUAN CARLOS,`. Máximo 2000 filas.
- **Previsualización**: «Filas leídas», «Se incorporarán», «Ya en el grupo», «Inconsistencias». Estado por fila:
  «Nuevo en SCIEM», «Se inscribirá», «Ya en el grupo», «Inconsistente». Botón «Continuar con {n} estudiantes».
  - Incompleto: «Falta el código SIS», «Faltan los apellidos», «Faltan los nombres», «Falta la carrera: agregue la
    columna «Carrera» o elija la carrera de esta nómina».
  - Formato: «El código SIS debe tener solo dígitos», «El código SIS debe tener entre 8 y 12 dígitos».
  - Duplicado: «Fila repetida en el archivo», «Código SIS repetido con datos distintos: no se importa ninguna de las
    filas». Otro: «La carrera no corresponde a este grupo».
- **Confirmación**: «Se incorporan», «Nuevos en SCIEM», «Ya inscritos», «Inconsistentes». Aviso «La carga es
  aditiva» y «Ningún otro grupo se modifica.». Botón «Confirmar importación» («Importando…»).
- **Resultado** «Nómina actualizada»: «Nuevos en SCIEM», «Estudiantes inscritos», «Ya inscritos», «Filas
  inconsistentes», «Filas procesadas»; botón «Volver a la nómina».
- Errores: «La previsualización expiró o ya fue confirmada. Vuelva a cargar el archivo.», «La nómina de este grupo
  ya no se puede cargar», «No se pudo procesar la nómina».

### 3.2 Solicitar registro previo (`/registro-previo`, Doc. e Inv.)

- «Envíe el enlace de registro de identidad a los estudiantes de su nómina. Quien ya se registró o tiene un enlace
  vige…». Campo «Grupo-materia» («Seleccione un grupo»); sin grupos: «No tiene grupos activos».
- Totales «En la nómina», Registrados, «Con enlace vigente», «En cola de envío», Pendientes, «Error o revisión».
  Filtro: Todos, Pendiente, «Error de envío», «Requiere revisión», «En cola», «Enlace vigente», Registrado.
- Detalle: «Registró el {fecha}», «Vence el {fecha}», «Saldrá en los próximos minutos», «El correo no se pudo
  enviar el {fecha}», «No se sabe si el correo salió; puede reenviarlo», «Su enlace venció el {fecha} sin
  registrarse», «Todavía no se le envió».
- Botón «Enviar enlaces ({n})». Confirmación «¿Enviar {n} enlaces de registro?»: «Pendientes · se envían», «Con
  error o en revisión · se reenvían», «Ya registrados · se omiten», «Con enlace vigente o en cola · se omiten». Al
  terminar: «Los correos salen por lotes; el estado se actualiza en esta vista.».
- Los correos salen por lotes (3 por minuto, 200 por día) al correo institucional o a `{cod_sis}@est.umss.edu`. El
  enlace vale 7 días y el Docente no puede cambiarlo.

## 4. Exámenes (Doc., Inv.; Aux. en 4.6)

### 4.1 Estados y ciclo de vida

| Momento | Qué pasa | Quién |
|---|---|---|
| Registro | Queda Programado («Examen registrado · Programado») | Docente |
| Apertura del control | Se abre solo N minutos antes del inicio (0 a 120, por defecto 10) | El sistema |
| Inicio | A la hora programada pasa a En curso, solo. **Nadie lo inicia a mano** | El sistema |
| Fin programado | Aviso «Fin del horario del examen»; se puede ampliar o terminar | Docente responsable |
| Ampliación | Una sola vez, 10, 15, 20 o 30 minutos | Docente responsable |
| Terminar | «Terminar examen»: pasa a Finalizado, irreversible | Docente responsable (no el colaborador) |
| Cierre automático | Fin vigente + 10 minutos: «Examen finalizado automáticamente» | El sistema |
| Nunca iniciado | Sigue Programado 120 minutos después del fin: se cierra solo | El sistema |
| Cancelar | Solo Programado y con el control cerrado: «El examen quedará cancelado y no se eliminará» | Docente creador |

- Duración máxima: 1439 minutos, ampliación incluida. Hora del campus: La Paz (UTC−4).
- Avisos de bloqueo: «Este examen está programado: puede modificar su información general y sus grupos.»; «El
  control de ingreso de este examen ya se abrió: la información general y sus grupos quedaron fijos.»; «Este examen
  está en curso: su información general y sus grupos quedaron fijos.»; «Este examen ya finalizó: su información
  general y sus grupos quedaron fijos.»; «Este examen fue cancelado: ya no admite cambios y no se tomará.».

### 4.2 Registrar, consultar, editar y cancelar

- **Registrar examen** (`/examenes/nuevo`): «Materia» («Seleccionar materia...»), «Nombre del examen» («Ej. Primer
  Parcial», máximo 25), «Fecha» («Seleccionar fecha»), «Hora de inicio» (hh, mm y «Período» AM/PM), «Duración» (90
  por defecto), «Apertura del control de ingreso» (10 por defecto, máximo 120), «Categoría» (REGULAR o MESA),
  ambientes (al menos uno) y «Normas del examen» (hasta 255).
  - Grupos: solo de la materia y con nómina; los demás, «Sin nómina · no seleccionable».
  - Capacidad: «Faltan {n} lugares. Modifique los ambientes antes de la apertura del control.»; confirmación
    «Revise antes de confirmar» con «Volver al formulario» y «Crear de todos modos».
  - Al terminar: «Examen registrado · Programado»; botones «Ver en Programados» o «Volver a exámenes del grupo»,
    «Crear otro examen», «Ver detalle del examen».
  - Mensajes: «El nombre del examen es obligatorio.»; «El nombre del examen no debe exceder los 25 caracteres.»;
    «La materia es obligatoria. Debe seleccionar una materia válida.»; «La fecha del examen es obligatoria.»; «La
    hora de inicio es obligatoria.»; «La fecha y hora deben ser posteriores a la actual»; «La duración debe ser un
    número entero de minutos, mayor a cero y menor a 24 horas.»; «Los minutos de apertura no pueden superar 120.»;
    «El ambiente es obligatorio. Debe seleccionar un ambiente para el examen.»; «Debe elegir al menos un grupo
    habilitado para vincular al examen.»; «Todos los grupos seleccionados deben pertenecer a la materia y tener
    nómina cargada.»; «Por favor complete todos los campos obligatorios del formulario.».
- **Programados** (`/examenes/programados`): «Sus exámenes del período vigente, del más próximo al más lejano.».
  Botón «Nuevo examen»; acción «Configurar» o «Ver detalle». Vacío: «No tiene exámenes programados», con
  «Programar mi primer examen».
- **Detalle**: «Fecha y hora», «Tipo de examen», grupos («Grupo {n} ({cantidad})»), ambientes («Aula {n}
  ({capacidad})»), «Normas del examen». Botones por estado: Programado «Editar examen» y «Cancelar examen»; control
  abierto «Controlar ingreso»; En curso además «Ver examen en curso»; Finalizado «Generar reporte».
  - Colaborador: «Usted colabora en este examen: puede consultarlo y controlar el ingreso, pero solo el docente
    que lo…». Cancelar: «Sí, cancelar examen» («Cancelando...»).
- **Editar examen** (`/examenes/editar`): «Elija el examen que desea modificar. Solo aparecen sus exámenes
  programados.». Botones «Guardar de todos modos», «Cancelar edición», «Cancelar examen», «Controlar ingreso».
  Ajeno: «Solo el docente que lo creó puede ver y modificar este examen.».

### 4.3 Habilitados y distribución

- **Cargar lista de habilitados** (`/examenes/habilitados`): «Seleccione un examen y cargue el archivo con los
  estudiantes habilitados.».
  - Contexto: Materia, Grupos, Fecha, «Hora de inicio», Ambientes; «En la nómina del examen», «Habilitados», «No
    habilitados». Estados: «Habilitado», «No habilitado», «Caso especial».
  - Archivo «Lista de asistencia o de entregas en CSV o XLSX con los códigos SIS.», botones «Elegir archivo» y
    «Descargar plantilla» (la misma plantilla de nómina).
  - Vista previa: «Coinciden con la nómina», «De la nómina no figuran», «No están en la nómina», «Filas con
    error». Aviso «Se reemplazará la lista actual.», botones «Cancelar» y «Reemplazar la lista».
  - Resultado: «Filas leídas», «Filas con error», «Fuera de la nómina», «Quedaron no habilitados» o «Ningún
    estudiante quedó no habilitado». Quien no figura en el archivo queda «No habilitado».
  - Lista completa con desplazamiento (sin paginación): Código SIS, Estudiante, Grupo, Estado; búsqueda «Nombre o
    código SIS». Con el control abierto: «La lista de habilitados quedó fija. Solo se puede consultar.».
- **Distribuir habilitados** (`/examenes/distribucion`): «Distribuya a los estudiantes habilitados entre los
  ambientes del examen y revise los ajustes antes de guardar.».
  - Resumen: Habilitados, «No habilitados», «Capacidad total», Asignados, «Sin ambiente», «Lugares faltantes».
  - Botones «Distribuir por apellido» («Distribuyendo…»), «Guardar distribución» («Guardando…»), «Descartar
    cambios»; por estudiante «Asignar ambiente» o «Mover».
  - Mensajes: «Propuesta aplicada», «Revise los ambientes y pulse «Guardar distribución» para confirmar.»,
    «Distribución guardada», «El ambiente ya está lleno», «Capacidad insuficiente», «Sin estudiantes habilitados».
  - Durante el control: «La distribución sigue activa en el control de ingreso», botón «Dejar de usar la
    distribución»; «¿Dejar de usar la distribución?» («Esta acción no se puede deshacer.»), luego «Se dejó de usar
    la distribución». Desde ahí se entra por cualquier ambiente.

### 4.4 Auxiliares del Docente

- **Mis auxiliares** (`/mis-auxiliares`, solo Doc.): «Auxiliares asignados a sus grupos. Las cuentas las crea el
  administrador.». Columnas Auxiliar, Código SIS, Grupos, Exámenes. Botón «Asignar auxiliar». Menú por fila:
  «Mover de grupo», «Habilitar para examen», «Quitar de un examen», «Quitar de un grupo».
  - Modal: búsqueda «Nombre, código SIS», casillas de Grupos, botón «Asignar a {n} grupos». Sin cuenta: «No hay un
    auxiliar registrado con ese código», «El administrador debe crear la cuenta. Luego podrá asignarlo desde
    aquí.».
- **Habilitar auxiliar para el examen** (`/examenes/auxiliares`, Doc. e Inv.): «Elija el examen para habilitar
  auxiliares de grupo o crear auxiliares temporales. Solo aparecen sus exámenes…».
  - «Auxiliares del examen»: sugeridos de los grupos con «Habilitar»; búsqueda de otros («Busque por nombre o
    código SIS, aunque no pertenezcan a los grupos del examen.»). Ambiente: «Sin asignar», luego «Ambiente
    asignado». Quitar: «Quitar auxiliar del examen», «Sí, quitar».
  - Solo lectura: «El control de ingreso ya empezó o el examen no permite modificaciones. Esta vista es de solo
    lectura.».
- **Auxiliares temporales** (misma página): «Personas de confianza que ayudan en la puerta solo en este examen, sin
  código SIS. Su cuenta vence a las 23:59 del día del examen.».
  - «Crear auxiliar temporal»: «Nombres» \*, «Apellidos» \*, «CI» \*, «Teléfono (opcional)», «Ambiente» \*.
  - El sistema genera «Código» (`TMP` + 4 dígitos) y «Contraseña» (10 caracteres): «Guarde esta contraseña: no se
    volverá a mostrar.», botones «Copiar» / «Copiado» y «Listo».
  - Por fila: «Código», «Ambiente», «Vence»; «Regenerar contraseña» («La anterior dejará de funcionar y su sesión se
    cerrará.») y «Desactivar» («Perderá el acceso de inmediato y la cuenta no se puede volver a activar.»).
  - Cierre: «Desactivado por el docente», «Venció al terminar el día del examen», «Examen cancelado».
  - Mensajes: «Ingrese el CI.», «El CI no tiene un formato válido.», «El teléfono no tiene un formato válido.»,
    «Debe elegir el ambiente del auxiliar temporal.».

### 4.5 Docentes colaboradores

- **Invitar docentes colaboradores** (`/colaboradores/invitar`, solo Doc. creador): «Examen» («Seleccione un
  examen programado») y «Docente» («Buscar por nombre o código SIS»); solo docentes de la misma materia; ya
  invitados: «Ya invitado».
  - Diálogo «Invitar docente colaborador»: «La invitación se enviará solo cuando la confirme y quedará en estado
    Pendiente.». Opciones «Permitir que agregue sus grupos al examen» y «Mostrar la lista separada por grupo».
    Botón «Enviar invitación». Tabla «Invitaciones enviadas»: Pendiente, Aceptada, Rechazada, «Sin efecto».
- **Invitaciones recibidas** (`/invitaciones`, Doc. e Inv., con insignia): pestañas Pendientes, Aceptadas,
  Cerradas. Botones «Aceptar invitación» o «Aceptar con {n} grupos» y «Rechazar invitación».
  - El colaborador puede: controlar el ingreso en cualquier ambiente; registrar retrasos, situaciones e
    incidencias; ver el examen en curso, el reporte final y el historial.
  - No puede: editar o cancelar el examen; asignar grupos y auxiliares; invitar a otros; terminar el examen.
  - Vence al abrirse el control: «La invitación ya no se puede responder: el examen ya abrió el control de
    ingreso.».

### 4.6 Mis exámenes (Aux.)

- `/mis-examenes`: «Exámenes en los que usted controla el ingreso.». Estados Programado y «En curso». Sin
  ambiente: «Aún sin ambiente asignado. El docente lo asignará antes de abrir el control.». Botones «Controlar
  ingreso» y «Ver examen en curso».

### 4.7 Durante el examen

- **Controlar tiempo del examen** (`/examenes/controlar-tiempo`): «Minutos concedidos» y, al ajustar, «Duración
  total en minutos»; botones «Iniciar cronómetro» y «Guardar ajuste». Avisos «Quedan 10 minutos o menos.» y
  «Tiempo agotado». Una tarjeta flotante muestra el cronómetro en las demás pantallas.
- **En curso** (`/examenes/en-curso`): «Tiempo restante», «Inicio programado», «Ingreso ordinario abierto». Totales
  «A tiempo», «Con retraso», Ausentes, «No habilitados», Expulsados; filtros Presentes, «Con retraso», Ausentes,
  «No habilitados», Expulsados, Todos. El Auxiliar ve «Solo su ambiente»; el Docente, «Todos los ambientes».
- **Terminar examen** (`/examenes/terminar`): «Seleccione un examen en curso para consultar su horario y
  finalizarlo.». «Horario programado original», botones «Ampliar tiempo» y «Terminar examen». Confirmación: «Al
  finalizar el examen, no podrá registrar nuevos ingresos, reportar nuevas incidencias ni utilizar el cronómetro.
  Esta acción es irreversible.». Antes de hora: «El examen aún no llega a su hora de finalización».
- **Ampliar tiempo**: «El horario del examen solo puede ampliarse una vez. Los minutos se sumarán a la hora de
  finalización programada.». «Tiempo adicional», botón «Confirmar ampliación», luego «Horario ampliado
  correctamente».
- **Avisos de horario** (en cualquier pantalla): «Fin del horario del examen», «Horario del examen ampliado», «Fin
  del horario ampliado», «Pendiente de cierre automático», «Examen finalizado», «Examen finalizado
  automáticamente».

### 4.8 Historial y reporte final

- **Historial de mis exámenes** (`/historial`): «Sus exámenes finalizados. Solo lectura.», filtro «Todas las
  materias». Resumen: «A tiempo», «Con retraso», Ausentes, «No habilitados», «Sin clasificar», Incidencias;
  tarjetas «Línea de tiempo» y «Por ambiente» (Ambiente, Presentes, Controló).
- **Generar reporte de examen** (`/examenes/reportes`): «Elija uno de sus exámenes finalizados para ver su reporte
  final.». Secciones «Datos del examen», «Asistencia por grupo», «Estudiantes», «Incidencias». Botones «Descargar
  PDF» y «Descargar Excel». Sin incidencias: «No se registraron incidencias en este examen».

## 5. Control de ingreso (Doc., Inv., Aux.)

### 5.1 Lista y pantalla de control

- **Lista** (`/control-ingreso`): estados «Ingreso abierto», «Ingreso terminado», «No se pudo abrir». Textos
  «Apertura programada: {hora}», «Se abrirá automáticamente a las {hora} · faltan {tiempo}.», «La apertura
  automática estaba prevista a las {hora}.». Nadie abre el control a mano.
- **Pantalla de control** (`/examenes/:examId/control-ingreso`), pensada para el celular:
  - Docente: «Ambiente de control» («Seleccionar ambiente»). Auxiliar sin ambiente: «No hay un ambiente de control
    asignado. Solicite al docente que asigne uno.».
  - Campos «Código SIS» y «Carnet de identidad (CI)», con sugerencias («Resultados por {campo}»); «Buscar
    estudiante por nombre» («No hay coincidencias en este examen.»). Botón «Verificar estudiante»
    («Verificando…»).
  - Mensajes: «Ingrese un código SIS o un CI.», «El código SIS debe tener exactamente 9 dígitos.», «El CI no tiene
    un formato válido. Ejemplos: 7894561 o 7894561-1B.», «Seleccione un ambiente de control.».
- **Ficha del resultado**: foto («Fotografía de {nombre}»); sin foto, las iniciales sobre fondo de marca y «Sin
  fotografía».
  - Veredictos: AUTORIZADO, «AUXILIAR DEL EXAMEN», «NO AUTORIZADO», «NO HABILITADO», «CI NO COINCIDE», «INGRESO
    DUPLICADO», «AULA INCORRECTA», «AULA NO ASIGNADA», «INGRESO RECHAZADO». Entrar por otro ambiente se permite con
    aviso.
  - Estados: «No inscrito en este examen», «No habilitado para este examen».
  - Botones «Aceptar ingreso» («Registrando…») y «Rechazar». Mensajes «Ingreso registrado: {nombre}.» e «Intento
    rechazado y registrado.».
- **CI**: se guarda cifrado y nunca se muestra. La ficha muestra el CI escrito por quien controla, con «·
  coincide», «· No coincide» o «· sin CI registrado»; sin CI escrito, «No ingresado». Sin CI en la ficha: «El CI
  no figura en la ficha. Puede continuar con el código SIS.».
- **Motivos de rechazo**: «Estudiante no encontrado», «No pertenece al examen», «No está habilitado para este
  examen», «El estudiante ya registró su ingreso», «El estudiante debe ingresar por otro ambiente», «Documento no
  válido», «Identidad dudosa o posible suplantación», «Rechazo por decisión del controlador», «Otro motivo».
- **Pestañas** «Ingresos» y «Rechazos · {n}»: un rechazo se envía al Docente con «Reportar incidencia» («Ya
  reportado»; «Enviado a revisión del docente»).
- **Cerrar ingreso ordinario** (Doc., En curso): «¿Cerrar el ingreso ordinario?»: «Al cerrar el ingreso
  ordinario se habilitará el registro con retraso. La hora de inicio del examen no cambia.». Botones «Todavía no»
  y «Cerrar ingreso ordinario» («Cerrando…»); luego «El ingreso ordinario terminó» y «Ir a ingreso con retraso».
- Fin: «El examen ha finalizado. El control de ingreso normal ya no está disponible.».
- Las pantallas de control, seguimiento, en curso y retrasos se actualizan solas cada pocos segundos. Si pierden
  la conexión, avisan que los datos no están actualizados y que reintentarán.

### 5.2 Registrar estudiante con retraso (`/retrasos`)

- «Exámenes en curso en los que puede registrar estudiantes con retraso.», botón «Registrar con retraso». Campos
  «Ambiente de control», «Ambiente de ingreso»; código: «Ingrese el código SIS de 9 dígitos.».
- **Docente**: registra con «Registrar con retraso» («Registrando…»): «Ingreso con retraso registrado: {nombre} a
  las {hora}.».
- **Auxiliar**: «Enviar solicitud» («Enviando…»), luego «Esperando al docente», «Solicitud enviada a las {hora}. No
  deje ingresar todavía.»; respuesta «Ingreso autorizado» o «Solicitud rechazada por el docente».
- **Docente que recibe**: «Solicitud de ingreso con retraso: {nombre} · {ambiente}», botones «Autorizar» y
  «Rechazar». Tabla «Solicitudes de ingreso con retraso» (Estudiante, Ambiente, Hora, «Solicitado por», Estado,
  Acciones; Pendiente, Autorizada, Rechazada).
- Ya ingresó a otro examen: «VERIFIQUE SU IDENTIDAD», «Ya ingresó a {examen}», «¿Registrar de todos modos?» con
  «Registrar de todos modos» o «Enviar solicitud de todos modos».
- Fuera de tiempo: «El examen no está en curso»; «Tiempo del examen cumplido»: «El tiempo del examen terminó; ya no
  se pueden registrar ingresos con retraso.». Exceso: «Muchas consultas seguidas. Intente de nuevo en {n} s.».

### 5.3 Registrar estudiante excepcional (`/estudiante-excepcional`, solo Doc.)

- «Agregue a la lista de uno de sus exámenes En curso a un estudiante que no figura en ella, como una
  convalidación o una i…». Sin exámenes: «No tiene exámenes En curso»; «Solo puede registrar estudiantes
  excepcionales mientras su examen está En curso.».
- Pasos: «Examen» («Elija un examen») → «Código SIS» y «Buscar» → «Grupo en el que se contará en el examen»,
  «Carrera», «Ambiente», «Motivo del registro excepcional» (5 caracteres o más) → «Registrar estudiante»
  («Registrando…»): «Estudiante excepcional registrado.».
- Mensajes: «No se encontró a ningún estudiante con este código»; «El código SIS debe tener entre 8 y 9
  dígitos.»; «Ya figura en la lista de estudiantes de este examen»; «El ambiente está lleno; puede registrar al
  estudiante igualmente.»; botón «Buscar otro código».
- Solo entra a la lista del examen («Caso especial»), no a la nómina. En el seguimiento: «Excepcionales».

### 5.4 Seguimiento de ingreso (`/examenes/seguimiento-ingreso`)

- «Seleccione un examen para consultar el ingreso de sus estudiantes.» (solo ingreso abierto o En curso), botón
  «Consultar seguimiento».
- Columnas Código SIS, «Apellidos y nombres», Carrera, Grupo, Ambiente, Habilitación, «Estado de ingreso», «Hora de
  ingreso». Totales «Total de estudiantes», Habilitados, «No habilitados», «Ingresaron a tiempo», «Ingresaron con
  retraso», Pendientes. Filtros Carrera, Ambiente, Habilitación, «Estado de ingreso», «Tipo de estudiante»
  (Regulares / Excepcionales), «Limpiar filtros». 50 por página.
- Estados: Pendiente, «A tiempo», «Con retraso», «No aplica». Ambiente: Real, «Asignado al excepcional»,
  Planificado, Disponible. Al terminar: «La consulta del examen ha terminado».
- Lo usan Docente, Docente invitado, Auxiliar y Auxiliar temporal, cada uno sobre sus exámenes.

## 6. Incidencias y situaciones (Doc., Inv., Aux.)

- **Tipos de falta**: «Copia en examen» (uso de apuntes, comunicación o copia de respuestas); «Suplantación de
  identidad» (rendir en nombre de otra persona); «Material no permitido» (material, dispositivos o ayudas no
  autorizados); «Conducta indebida» (altera el orden o desacata las indicaciones).
- **Reportar incidencia** (`/reportar-incidencia` o «Reportar» en «En curso»): «Reporte de faltas de estudiantes
  presentes mientras el examen está en curso.». Solo En curso y sobre presentes. El Auxiliar, solo en su ambiente.
  Filtros «Ambiente» y «Nombre, código SIS o CI». También desde la pestaña «Rechazos» del control.
  - Diálogo: «El docente del examen la revisará antes de que llegue a la Central de Riesgo.». «Elija el tipo de
    falta»; descripción «Describa lo ocurrido durante el examen» o «…durante el intento de ingreso» (10 a 500).
  - «Evidencia (opcional)»: jpg, png o pdf hasta 5 MB («Formato o tamaño no permitido. Use jpg, png o pdf de hasta
    5 MB.»).
  - «Retirar al estudiante del examen»: «Al enviar se registrará su retiro inmediato. El reporte quedará pendiente
    de revisión.». El retirado aparece como «Expulsado · {hora}».
  - «Enviar a revisión» («Enviando…»), luego «Enviado a revisión del docente».
- **Revisar reportes de incidencias** (`/incidencias`, Doc. e Inv., con insignia): «Reportes de sus exámenes que
  esperan su revisión. Solo lo aprobado llega a la Central de Riesgo.». Pestañas Pendientes y Revisadas;
  «Ordenar por» («Más antiguas primero» / «Más recientes primero»).
  - Detalle: «Reportó {nombre} ({rol})»; retiro: «Sí, registrado al enviar el reporte»; evidencia «ver en tamaño
    completo».
  - Aprobar: «Motivo de la aprobación (opcional)», «Aprobar y registrar» («Aprobando…»), luego «Incidencia
    aprobada».
  - Rechazar: «El reporte no entrará a la Central de Riesgo. Explique por qué para que quede constancia.»; «Motivo
    del rechazo» («La observación es obligatoria.»); «Rechazar incidencia», luego «Incidencia rechazada», «El
    reporte no entró a la Central de Riesgo.».
  - Estados: «Aprobado · en Central de Riesgo», «Aprobado · retirado de la Central de Riesgo», «Rechazado · no
    entra a la Central de Riesgo»; distintivos «En Central de Riesgo» y «Retirado de la Central de Riesgo».
- **Registrar situación excepcional** (`/situacion-excepcional`; Doc., Inv. y Aux., no el temporal): «Cambios de
  ambiente y observaciones de identidad de estudiantes presentes.». Desde la apertura del control hasta el fin
  («Las situaciones excepcionales se registran desde que se abre el control de ingreso hasta que termina el
  examen.»).
  - Diálogo: «Registre un cambio de ambiente o un problema de identificación del estudiante.». «Tipo de situación»:
    «Cambio de ambiente» («Ambiente de destino» y «Motivo»: «Indique el motivo del cambio.») o «Problema de
    identificación» («Descripción», 10 o más; queda «Identidad observada» y sigue presente; «Una observación de
    identidad no cambia el ambiente.»). Máximo 500.
  - «Registrar situación» («Registrando…»). Historial: «Cambio desde {aula} a {aula}».

## 7. Central de riesgo (Adm. y Doc.; el Inv. no tiene acceso)

- Un registro entra después de dos pasos: alguien reporta la incidencia y el Docente del examen la aprueba.
- **Consultar** (`/central-riesgo`): «Antecedentes confirmados por doble comprobación, de toda la institución.
  Solo lectura.». Filtros «Buscar por nombre o código SIS» y «Tipo de falta» («Todos los tipos»).
  - Panel «Registro de la Central de Riesgo» («Solo lectura»): Examen, Ambiente («Aula {n} · {hora}»), Reportó,
    Aprobó, Observación, Registro, Descripción, Evidencia. No existe: «Registro no encontrado».
  - Vacíos: «Aún no hay registros en la Central de Riesgo» («Los reportes aprobados aparecerán aquí cuando se
    confirmen.») y «No hay registros que coincidan» («Limpiar filtros»).
- **Rectificar registro de la central** (`/rectificar-registro`, solo Adm.): «Solicite al docente que aprobó el
  reporte retirar de la Central un registro aprobado por error. El registro sigue activo h…».
  - Búsqueda «Código SIS, carnet de identidad o nombre del estudiante» («Ej.: 202312345, 7654321 o Pérez»), botón
    «Buscar»; por nombre, 3 caracteres o más; sin resultados: «No se encontró ningún estudiante con ese dato».
  - Registros activos: Fecha, Examen, «Tipo de falta», Aprobó; con solicitud: «Esperando confirmación del
    docente». Sin registros: «El estudiante no tiene registros activos en la Central de Riesgo».
  - Rectificados: «Fecha del registro», Examen, «Tipo de falta», «Rectificado el», Administrador, Aprobó, Motivo;
    «Ya no figuran en la Central de Riesgo. Solo se consultan: no se pueden reactivar.».
  - Ficha («Solo lectura: revise el registro antes de rectificarlo»): Estudiante, «Código SIS», Examen, Materia,
    «Fecha del examen», «Fecha y hora del hecho», Aula, «Tipo de falta», Reportó, Aprobó, «Ingresó a la Central»,
    Descripción, Evidencia.
  - Motivo obligatorio, 10 a 500 («El motivo es obligatorio», «El motivo debe tener al menos 10 caracteres.»).
  - Caso normal: «Enviar solicitud al docente»; «¿Enviar la solicitud de rectificación?», «Sí, enviar
    solicitud»; «Solicitud enviada a {docente}: el registro «{tipo}» …». El registro sigue activo hasta que el
    Docente acepte.
  - Aprobador con el rol docente cerrado hace 180 días o más: «{docente} ya no es docente activo»; «Anular
    registro», «¿Anular este registro?», «Sí, anular registro»; «Registro rectificado: «{tipo}» de {estudiante} ya
    no figura en la Central de Riesgo.».
  - Una sola solicitud pendiente por registro; tras un rechazo o vencimiento se puede enviar otra, sin tope.
- **Solicitudes de rectificación** (`/solicitudes-rectificacion`, Doc. e Inv., con insignia): «El administrador
  pide retirar de la Central un registro cuyo reporte usted aprobó. Acepte para retirarlo o rechácelo…». Solo
  responde quien aprobó el reporte.
  - Tarjeta: Examen, Materia, «Fecha del examen», «Fecha y hora del hecho», Solicita, Vence, «Descripción del
    reporte», «Evidencia del reporte», «Motivo de la solicitud»; «Vence en {tiempo}» o «Vence pronto».
  - Aceptar: «¿Aceptar la rectificación?», «Sí, aceptar»; «Aceptó la solicitud: el registro de {estudiante} ya no
    figura en la Central de Riesgo.».
  - Rechazar: motivo obligatorio y «Adjuntar una imagen» opcional (jpg, png o webp hasta 5 MB); «Rechazar
    solicitud»; «¿Rechazar la solicitud?»: «El registro {…} seguirá en la Central de Riesgo y el administrador verá
    su motivo.», «Sí, rechazar».
  - Plazo de 7 días; luego «Vencida»: «La solicitud venció sin respuesta: el registro sigue en la Central y el
    administrador puede enviar otra.». Sección «Respondidas y vencidas»: Aceptada, Rechazada, Vencida.

## 8. Bitácora y reportes (Adm.)

- **Bitácora** (`/bitacora`): «Operaciones registradas en el sistema, de la más reciente a la más antigua. Solo
  lectura.». Filtros «Buscar por nombre o código SIS», Acción («Todas las acciones»), Módulo («Todos los
  módulos») y fechas («La fecha de inicio debe ser anterior a la fecha de fin.»). 50 por página.
  - Detalle «Detalle de la operación» («Solo lectura»): «Fecha y hora», Usuario, «Docente del examen», Acción,
    Módulo, «Registro afectado» y los campos cambiados. Nunca muestra contraseñas, CI, fotos ni evidencias.
  - Módulos: Cuentas, Roles, Grupos, «Catálogo académico», Ambientes, Exámenes, Auxiliares, «Control de ingreso»,
    Incidencias, Situaciones, «Central de riesgo», Otros. Las 47 acciones van en un apéndice
    (`config/sciem.php`, `bitacora.etiquetas_accion`).
  - Vacíos: «Aún no hay operaciones registradas», «No hay operaciones que coincidan» («Limpiar filtros»),
    «Operación no encontrada».
- **Generar reporte de bitácora** (`/reportes/bitacora`): «Consulte y exporte las operaciones registradas en el
  sistema.». Filtros «Desde \*», «Hasta \*», usuario, Acción, Módulo; «Limpiar filtros», «Generar reporte»
  («Generando...»); «Presione Generar reporte para aplicar los cambios.».
  - Resultado: «Total de operaciones», «Usuarios distintos», «Operaciones por acción»; tabla «Fecha y hora»,
    Acción, Módulo, «Registro afectado». «Descargar PDF» y «Descargar Excel».
  - Mensajes: «La fecha de inicio es obligatoria.», «La fecha de fin es obligatoria.», «Ingrese fechas validas.»,
    «Sin operaciones en este rango», «Error de descarga».
- **Reporte intentos a exámenes ajenos** (`/reportes/intentos`): título «Intentos de ingreso a exámenes ajenos»,
  «Estudiantes que intentaron ingresar a un examen que no les corresponde.». Filtros Desde, Hasta, Facultad
  («Todas»); «Descargar PDF»; enlace «Ver en la Central de Riesgo»; vacío «Sin intentos en este rango».

## 9. Registro de identidad del estudiante (Ap. A)

- El estudiante no tiene cuenta. Recibe por correo el enlace que pidió el Docente (§3.2) y registra su CI y una
  foto de su rostro. La foto aparece en la ficha del control y el CI se compara en la puerta.
- Página `/registro-identidad/:token`: «Confirme sus datos y registre su CI y una foto de su rostro para el
  control de ingreso de sus exámenes.». Sección «Sus datos», casilla «Confirmo que estos datos son míos.».
- Campos: «Número de CI» \* («Ej.: 7894561», solo dígitos, hasta 12); «Compl.» («Ej.: 1B», hasta 2); «Fotografía
  del rostro» \* («Tomar foto» / «Tomar otra», «Elegir de la galería» / «Elegir otra»; JPG o PNG, 5 MB, mínimo
  240 × 300 píxeles).
- Revisión «Revise sus datos» («Así quedará su registro para este período. Si algo no está bien, vuelva a
  editar.»), botones «Confirmar y enviar» y «Volver a editar».
- Mensajes: «Confirme que los datos son suyos.», «Ingrese su número de CI.», «El número de CI solo lleva
  dígitos.», «El complemento solo lleva letras o números (hasta 2).», «Falta la fotografía.», «Formato no
  permitido. Use JPG o PNG.», «La foto supera 5 MB.», «Demasiados intentos. Espere un minuto e intente de nuevo.».
- Finales: «Registro recibido» («Ya puede cerrar esta página. En la puerta de su examen lleve su carnet de
  identidad.»); «Registro ya completado» («Este enlace ya se usó. No se muestran datos por seguridad.»); «El enlace
  ya venció» («Pasaron más de 7 días desde que se envió. Si todavía necesita registrarse, pida a su docente un
  enlace nuevo.»); «Falta el enlace de registro».
- Privacidad: «Nadie en SCIEM puede ver el número. En la puerta solo se comprueba si coincide.».

| Imagen | Quién la sube | Límite | Dónde se ve |
|---|---|---|---|
| Foto del rostro | El estudiante, por el enlace | JPG o PNG, 5 MB, mínimo 240 × 300 | Ficha del control de ingreso |
| Evidencia de incidencia | Quien reporta | jpg, png o pdf, 5 MB | Revisión de incidencias y Central de riesgo |
| Imagen del rechazo de rectificación | El Docente aprobador | jpg, png o webp, 5 MB | Solicitud («Descargar imagen del rechazo») |
