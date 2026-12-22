export function fieldId(id, name) {
  return id || name?.replaceAll('.', '-') || `field-${Math.random().toString(36).slice(2)}`
}
