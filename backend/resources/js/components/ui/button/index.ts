import type { VariantProps } from "class-variance-authority"
import { cva } from "class-variance-authority"

export { default as Button } from "./Button.vue"

// Nút của CRM theo bộ mẫu; kiểu dáng nằm trong các lớp crm-btn của resources/css/app.css.
export const buttonVariants = cva(
  "crm-btn [&_svg]:pointer-events-none [&_svg]:shrink-0",
  {
    variants: {
      variant: {
        default: "crm-btn-primary",
        destructive: "crm-btn-danger",
        outline: "crm-btn-secondary",
        secondary: "crm-btn-secondary",
        ghost: "crm-btn-link",
        link: "crm-btn-link",
        "danger-outline": "crm-btn-danger-outline",
        "brand-outline": "crm-btn-brand-outline",
      },
      size: {
        "default": "",
        "sm": "crm-btn-sm",
        "lg": "h-10 px-6",
        "icon": "size-9 px-0",
        "icon-sm": "size-8 px-0",
        "icon-lg": "size-10 px-0",
      },
    },
    defaultVariants: {
      variant: "default",
      size: "default",
    },
  },
)
export type ButtonVariants = VariantProps<typeof buttonVariants>
