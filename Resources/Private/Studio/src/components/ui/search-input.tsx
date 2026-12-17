import * as React from 'react'

import { translate } from '@/lib/i18n'
import { cn } from '@/lib/utils'
import { FieldIconButton } from './field-icon-button'
import { Input } from './input'

/**
 * The panel toolbars' search/filter field: an Input with a leading
 * magnifying-glass icon and, while it holds text, a trailing button that
 * clears it. Grows inside a flex row by default (min-w-0 flex-1 on the
 * wrapper).
 *
 * Clearing goes through the field's own change event, as if the text had
 * been deleted by hand, so a controlled field needs no extra handler: its
 * onChange sees the empty value. The focus stays in the field. The
 * browser's own clear control is hidden, Chrome and Safari draw one for
 * type="search" and Firefox does not.
 */
function SearchInput({
  className,
  wrapperClassName,
  ref,
  ...props
}: React.ComponentProps<typeof Input> & { wrapperClassName?: string }) {
  const { onChange, value, defaultValue } = props
  const inputRef = React.useRef<HTMLInputElement>(null)
  // A caller's ref gets the input, as it would without the wrapper.
  React.useImperativeHandle(ref, () => inputRef.current as HTMLInputElement)
  // An uncontrolled field is followed through its change events.
  const [typed, setTyped] = React.useState(
    () => defaultValue !== undefined && String(defaultValue) !== '',
  )
  const hasText = value !== undefined ? String(value) !== '' : typed

  const clear = () => {
    const input = inputRef.current
    if (!input) return
    // React tracks the value it last rendered; a value set through the
    // prototype's setter, followed by an input event, reaches onChange.
    Object.getOwnPropertyDescriptor(
      HTMLInputElement.prototype,
      'value',
    )?.set?.call(input, '')
    input.dispatchEvent(new Event('input', { bubbles: true }))
    input.focus()
  }

  return (
    <div className={cn('relative min-w-0 flex-1', wrapperClassName)}>
      <i
        className="fas fa-magnifying-glass pointer-events-none absolute z-10 top-1/2 left-2.5 -translate-y-1/2 type-icon-m text-muted-foreground"
        aria-hidden
      />
      <Input
        type="search"
        {...props}
        ref={inputRef}
        onChange={(event) => {
          setTyped(event.target.value !== '')
          onChange?.(event)
        }}
        className={cn(
          'h-7.5 pl-7.5 [&::-webkit-search-cancel-button]:appearance-none',
          hasText && 'pr-7.5',
          className,
        )}
      />
      {hasText && !props.disabled && !props.readOnly && (
        <FieldIconButton
          icon="fa-xmark"
          label={translate('search.clear', 'Clear search')}
          keepFocus
          onClick={clear}
          className="absolute top-1/2 right-1 z-10 size-5.5 -translate-y-1/2"
        />
      )}
    </div>
  )
}

export { SearchInput }
