import { forwardRef, useCallback, useRef, type ComponentProps, type ReactNode } from 'react'

export interface FilePickerApi {
  /** Abre el selector de archivos del sistema (o la cámara, con `capture`). */
  open: () => void
}

type FilePickerProps = Omit<ComponentProps<'input'>, 'type' | 'className' | 'children'> & {
  /**
   * El disparador visible: un botón, una tarjeta o una zona. Cada pantalla conserva el suyo; con una función recibe
   * `open()`. Un `<label htmlFor={id}>` también sirve de disparador.
   */
  children?: ReactNode | ((picker: FilePickerApi) => ReactNode)
}

/**
 * Selector de archivos del sistema (docs/design/componentes.md): un `<input type="file">` oculto y accesible, más el
 * disparador que dibuje cada pantalla. Solo es la interfaz: `accept`, `multiple`, `capture`, `disabled`, los `aria-*`
 * y el `onChange` pasan tal cual, y la validación de tipo y tamaño sigue en cada feature.
 *
 * Expone el `ref` del input (para leer o limpiar su valor) y `open()`.
 */
export const FilePicker = forwardRef<HTMLInputElement, FilePickerProps>(function FilePicker(
  { children, ...props },
  forwardedRef
) {
  const inputRef = useRef<HTMLInputElement | null>(null)

  const setRef = useCallback(
    (node: HTMLInputElement | null) => {
      inputRef.current = node
      if (typeof forwardedRef === 'function') forwardedRef(node)
      else if (forwardedRef) forwardedRef.current = node
    },
    [forwardedRef]
  )

  const open = useCallback(() => inputRef.current?.click(), [])

  return (
    <>
      <input {...props} ref={setRef} type="file" className="sr-only" />
      {typeof children === 'function' ? children({ open }) : children}
    </>
  )
})
