import { useMemo, useState } from 'react'
import { Check } from 'lucide-react'
import { Button } from '@/components/ui/button'
import {
  Command,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
} from '@/components/ui/command'
import { DropdownChevron } from '@/components/ui/dropdown'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { normalizeSearch } from '@/lib/text'
import { cn } from '@/lib/utils'

export interface SearchableSelectOption {
  value: string
  label: string
  /** Texto sobre el que se busca; por omisión, la etiqueta. */
  searchText?: string
}

interface SearchableSelectProps {
  id: string
  /** Nombre accesible del combobox, que el texto del botón no reemplaza. */
  label: string
  value: string | null
  options: SearchableSelectOption[]
  onValueChange: (value: string) => void
  placeholder: string
  searchPlaceholder?: string
  emptyText?: string
  disabled?: boolean
  invalid?: boolean
  className?: string
}

/**
 * Selector con búsqueda: filtra en el cliente ignorando tildes y mayúsculas.
 *
 * El filtro es propio (`shouldFilter={false}` en cmdk) porque el de cmdk distingue tildes: con él,
 * «calculo» no encontraría «Cálculo I».
 */
export function SearchableSelect({
  id,
  label,
  value,
  options,
  onValueChange,
  placeholder,
  searchPlaceholder = 'Buscar por código o nombre',
  emptyText = 'Sin resultados',
  disabled = false,
  invalid = false,
  className,
}: SearchableSelectProps) {
  const [open, setOpen] = useState(false)
  const [search, setSearch] = useState('')

  const selected = options.find((option) => option.value === value) ?? null

  const visible = useMemo(() => {
    const term = normalizeSearch(search)

    if (term === '') {
      return options
    }

    return options.filter((option) =>
      normalizeSearch(option.searchText ?? option.label).includes(term)
    )
  }, [options, search])

  const handleOpenChange = (next: boolean) => {
    setOpen(next)

    if (!next) {
      setSearch('')
    }
  }

  return (
    <Popover open={open} onOpenChange={handleOpenChange}>
      <PopoverTrigger asChild>
        <Button
          id={id}
          type="button"
          variant="outline"
          role="combobox"
          aria-label={label}
          aria-expanded={open}
          aria-invalid={invalid || undefined}
          disabled={disabled}
          className={cn(
            'group/dropdown w-full justify-between border-input bg-field px-3 font-normal hover:bg-field aria-expanded:bg-field dark:border-input dark:bg-field dark:hover:bg-field',
            selected === null && 'text-muted-foreground',
            className
          )}
        >
          <span className="truncate">{selected?.label ?? placeholder}</span>
          <DropdownChevron />
        </Button>
      </PopoverTrigger>

      <PopoverContent align="start" className="w-(--radix-popover-trigger-width) p-0">
        <Command shouldFilter={false} label={`Buscar: ${label}`}>
          <CommandInput
            value={search}
            onValueChange={setSearch}
            placeholder={searchPlaceholder}
          />

          <CommandList className="sciem-scroll-thin">
            {visible.length === 0 ? (
              <p role="status" className="py-6 text-center text-sm text-muted-foreground">
                {emptyText}
              </p>
            ) : (
              <CommandGroup>
                {visible.map((option) => (
                  <CommandItem
                    key={option.value}
                    value={option.value}
                    // `CommandItem` agrega un check propio al final; aquí se usa el de abajo.
                    className="min-h-9 items-start md:min-h-8 [&>svg:last-child]:hidden"
                    onSelect={() => {
                      onValueChange(option.value)
                      handleOpenChange(false)
                    }}
                  >
                    <span className="min-w-0 break-words whitespace-normal">{option.label}</span>
                    <Check
                      className={cn(
                        'mt-0.5 ml-auto size-4',
                        option.value === value ? 'opacity-100' : 'opacity-0'
                      )}
                      aria-hidden="true"
                    />
                  </CommandItem>
                ))}
              </CommandGroup>
            )}
          </CommandList>
        </Command>
      </PopoverContent>
    </Popover>
  )
}
