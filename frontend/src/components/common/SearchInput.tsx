import type { ComponentProps } from 'react'
import { Search } from 'lucide-react'
import { InputGroup, InputGroupAddon, InputGroupInput } from '@/components/ui/input-group'

type SearchInputProps = Omit<ComponentProps<'input'>, 'type'> & {
  /** `search` donde el campo filtra un listado; el valor por defecto es un campo de texto común. */
  type?: 'search' | 'text'
}

/**
 * Campo de búsqueda del sistema (docs/design/componentes.md): un `InputGroup` con la lupa dentro del flujo, así
 * queda centrada en el campo aunque la fila de filtros sea más alta que él. `className` va al grupo: ahí se fija
 * el ancho (`sm:w-96`); el resto de las propiedades van al `input`.
 */
export function SearchInput({ className, type, ...props }: SearchInputProps) {
  return (
    <InputGroup className={className}>
      <InputGroupAddon align="inline-start">
        <Search aria-hidden="true" />
      </InputGroupAddon>
      {/* La «×» de type="search" es del navegador (solo Chrome y Safari) y no sigue el diseño ni el tema: se oculta.
          Esc sigue borrando el texto en esos navegadores. */}
      <InputGroupInput
        type={type}
        {...props}
        className="[&::-webkit-search-cancel-button]:appearance-none [&::-webkit-search-decoration]:appearance-none"
      />
    </InputGroup>
  )
}
