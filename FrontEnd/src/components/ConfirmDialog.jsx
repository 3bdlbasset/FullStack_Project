import Button from './ui/Button'
import Modal from './ui/Modal'

export default function ConfirmDialog({ title, description, confirmLabel = 'Confirm', busy = false, onConfirm, onCancel }) {
  return <Modal title={title} onClose={busy ? undefined : onCancel} footer={<><Button variant="secondary" disabled={busy} onClick={onCancel}>Cancel</Button><Button variant="danger" loading={busy} onClick={onConfirm}>{busy ? 'Working…' : confirmLabel}</Button></>}><p>{description}</p></Modal>
}
