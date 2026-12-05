/**
 * Reka UI `SelectItem` rejects `value: ''`. Option lists use this sentinel for
 * "all" / "none"; page state keeps `''`, so request building is unchanged.
 */
export const SELECT_EMPTY = '__empty__'

export function toSelectValue(value: string | null | undefined): string {
  return value == null || value === '' ? SELECT_EMPTY : value
}

export function fromSelectValue(value: unknown): string {
  return value == null || value === SELECT_EMPTY ? '' : String(value)
}
