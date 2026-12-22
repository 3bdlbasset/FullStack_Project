import api from './client'

export async function listClassrooms() { const { data } = await api.get('/classrooms'); return data.data }
export async function createClassroom(payload) { const { data } = await api.post('/classrooms', payload); return data.data }
export async function updateClassroom(id, payload) { const { data } = await api.patch(`/classrooms/${id}`, payload); return data.data }
export async function archiveClassroom(id) { const { data } = await api.post(`/classrooms/${id}/archive`); return data.data }
export async function unarchiveClassroom(id) { const { data } = await api.post(`/classrooms/${id}/unarchive`); return data.data }
export async function regenerateClassCode(id) { const { data } = await api.post(`/classrooms/${id}/regenerate-code`); return data.data }
export async function getClassroom(id) { const { data } = await api.get(`/classrooms/${id}`); return data.data }
export async function getClassroomStudents(id, page = 1) { const { data } = await api.get(`/classrooms/${id}/students`, { params: { page } }); return data }
export async function removeClassroomStudent(classId, studentId) { const { data } = await api.delete(`/classrooms/${classId}/students/${studentId}`); return data }
export async function getClassroomQuizzes(id) { const { data } = await api.get(`/classrooms/${id}/quizzes`); return data.data }
export async function syncClassroomQuizzes(id, quizIds) { const { data } = await api.put(`/classrooms/${id}/quizzes`, { quiz_ids: quizIds }); return data.data }
export async function listStudentClasses() { const { data } = await api.get('/student/classes'); return data.data }
export async function joinStudentClass(code) { const { data } = await api.post('/student/classes/join', { code }); return data.data }
export async function leaveStudentClass(id) { const { data } = await api.delete(`/student/classes/${id}`); return data }
