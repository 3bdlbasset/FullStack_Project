import Modal from '../ui/Modal'
import Button from '../ui/Button'

export default function SubmitDialog({ open, answered, total, busy, onCancel, onSubmit }) {
  if (!open) return null
  return <Modal title="Submit this attempt?" onClose={onCancel} footer={<><Button variant="secondary" disabled={busy} onClick={onCancel}>Keep working</Button><Button loading={busy} onClick={onSubmit}>Submit attempt</Button></>}><p>You have answered <strong className="text-ink">{answered} of {total}</strong> questions. {total - answered > 0 ? `${total - answered} unanswered ${total - answered === 1 ? 'question' : 'questions'} will be submitted blank.` : 'You have answered every question.'}</p><p className="mt-2">You cannot change answers after submitting.</p></Modal>
}
