/**
 * Límites de subida de fotos. Repiten los de `backend/config/sciem.php` (`uploads`); la prueba PhotoLimitTest del
 * backend falla si dejan de coincidir.
 */
export const MAX_PHOTO_KB = 9216
export const MAX_REPORT_FILES = 3

export const MAX_PHOTO_BYTES = MAX_PHOTO_KB * 1024
export const MAX_PHOTO_MB = MAX_PHOTO_KB / 1024

/** Lado largo y calidad JPG a los que el navegador reduce una foto antes de subirla (`sciem.imagenes`). */
export const IMAGE_MAX_EDGE = 2048
export const IMAGE_QUALITY = 0.85
