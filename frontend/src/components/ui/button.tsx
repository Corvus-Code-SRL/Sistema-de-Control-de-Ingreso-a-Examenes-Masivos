import * as React from "react"
import { cva, type VariantProps } from "class-variance-authority"
import { cn } from "cn"
import { Slot } from "radix-ui"

const buttonVariants = cva(
  "group/button inline-flex shrink-0 items-center justify-center rounded-lg border border-transparent bg-clip-padding text-sm font-medium whitespace-nowrap transition-all outline-none select-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-focus active:not-aria-[haspopup]:translate-y-px disabled:pointer-events-none disabled:opacity-50 aria-invalid:border-destructive aria-invalid:ring-3 aria-invalid:ring-destructive/20 dark:aria-invalid:border-destructive/50 dark:aria-invalid:ring-destructive/40 [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4",
  {
    variants: {
      variant: {
        default: "bg-primary text-primary-foreground hover:bg-primary/80",
        outline:
          "border-border bg-background hover:bg-muted hover:text-foreground aria-expanded:bg-muted aria-expanded:text-foreground dark:border-input dark:bg-input/30 dark:hover:bg-input/50",
        secondary:
          "bg-secondary text-secondary-foreground hover:bg-[color-mix(in_oklch,var(--secondary),var(--foreground)_5%)] aria-expanded:bg-secondary aria-expanded:text-secondary-foreground",
        ghost:
          "hover:bg-muted hover:text-foreground aria-expanded:bg-muted aria-expanded:text-foreground",
        destructive:
          "bg-destructive/10 text-danger-fg hover:bg-destructive/20 focus-visible:border-destructive/40 focus-visible:ring-destructive/20 dark:hover:bg-destructive/14 dark:focus-visible:ring-destructive/40",
        link: "text-brand-fg underline-offset-4 hover:underline",
        // Nueva: botón de peligro sólido (fondo rojo, texto blanco).
        danger:
          "bg-danger-solid text-on-solid hover:bg-danger-solid/90 focus-visible:border-destructive focus-visible:ring-destructive/40",
        // Acción pendiente que requiere atención (por ejemplo, asignar el rol a una cuenta sin rol).
        // Peligro contenido: borde y texto rojos, sin relleno (iniciar una acción irreversible).
        "danger-outline":
          "border-danger bg-transparent text-danger-fg hover:bg-danger-soft aria-expanded:bg-danger-soft focus-visible:border-danger focus-visible:ring-destructive/20",
        warning: "bg-warn text-on-accent hover:bg-warn/80",
        // Acción afirmativa y destacada (rectificar un registro). Blanco sobre `ok` (≥4.5:1); al pasar el
        // cursor o presionar se oscurece a `ok-fg`, porque `ok` con transparencia no alcanza 4.5:1.
        success:
          "bg-ok-solid text-on-solid hover:bg-ok-solid-hover active:bg-ok-solid-hover focus-visible:border-ok-solid focus-visible:ring-ok-solid",
      },
      size: {
        default:
          "h-12 gap-1.5 px-3 md:h-10 has-data-[icon=inline-end]:pr-2 has-data-[icon=inline-start]:pl-2",
        xs: "h-8 gap-1 md:h-6 rounded-[min(var(--radius-md),10px)] px-2 text-xs in-data-[slot=button-group]:rounded-lg has-data-[icon=inline-end]:pr-1.5 has-data-[icon=inline-start]:pl-1.5 [&_svg:not([class*='size-'])]:size-3",
        sm: "h-10 gap-1 md:h-8 rounded-[min(var(--radius-md),12px)] px-2.5 text-sm in-data-[slot=button-group]:rounded-lg has-data-[icon=inline-end]:pr-1.5 has-data-[icon=inline-start]:pl-1.5 [&_svg:not([class*='size-'])]:size-3.5",
        lg: "h-12 gap-2 px-5 font-semibold [&_svg:not([class*='size-'])]:size-5",
        icon: "size-12 md:size-10",
        "icon-xs":
          "size-8 md:size-6 rounded-[min(var(--radius-md),10px)] in-data-[slot=button-group]:rounded-lg [&_svg:not([class*='size-'])]:size-3",
        "icon-sm":
          "size-10 md:size-8 rounded-[min(var(--radius-md),12px)] in-data-[slot=button-group]:rounded-lg",
        "icon-lg": "size-12",
        // Acción flotante sola sobre la página (el cronómetro plegado): 44 px en todos los tamaños.
        "icon-float": "size-11 rounded-full [&_svg:not([class*='size-'])]:size-5",
      },
    },
    defaultVariants: {
      variant: "default",
      size: "default",
    },
  }
)

const Button = React.forwardRef<
  HTMLButtonElement,
  React.ComponentProps<"button"> &
    VariantProps<typeof buttonVariants> & {
      asChild?: boolean
    }
>(function Button(
  {
    className,
    variant = "default",
    size = "default",
    asChild = false,
    ...props
  },
  ref
) {
  const Comp = asChild ? Slot.Root : "button"

  return (
    <Comp
      ref={ref}
      data-slot="button"
      data-variant={variant}
      data-size={size}
      className={cn(buttonVariants({ variant, size, className }))}
      {...props}
    />
  )
})

Button.displayName = "Button"

export { Button, buttonVariants }