import { FieldMessage } from './ui/FieldParts'

export default function FieldError({ errors, name }) {
  return <FieldMessage error={errors?.[name]} />
}
