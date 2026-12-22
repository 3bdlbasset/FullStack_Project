export default function OptionLetter({ index = 0, className = '' }) {
  const letter = Number.isInteger(index) && index >= 0 ? String.fromCharCode(65 + index) : index
  return <span className={`grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-primary-50 text-xs font-extrabold text-primary-700 ${className}`} aria-hidden="true">{letter}</span>
}
