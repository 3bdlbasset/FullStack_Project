const keyFor = (quizId) => `qcm-question-edits-locked-${quizId}`

export function isQuestionEditingLocked(quizId) {
  return sessionStorage.getItem(keyFor(quizId)) === 'true'
}

export function markQuestionEditingLocked(quizId) {
  sessionStorage.setItem(keyFor(quizId), 'true')
}
