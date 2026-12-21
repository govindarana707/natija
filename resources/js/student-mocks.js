export const academicClasses = { '2083': ['Class 8', 'Class 9', 'Class 10'], '2082': ['Class 9', 'Class 10'], '2084': [] };
export const students = Array.from({ length: 14 }, (_, index) => ({
    id: `STU-${String(index + 1).padStart(4, '0')}`,
    name: ['Aarav Sharma', 'Aasha Thapa', 'Bibek Rai', 'Deepa Karki', 'Ishan Shrestha', 'Kabita Gurung', 'Manish Adhikari', 'Nisha Tamang', 'Pratik Basnet', 'Rina Magar', 'Sagar Poudel', 'Sujata Lama', 'Umesh Bista', 'Yamuna Nepal'][index],
    dob: `2011-${String(index % 9 + 1).padStart(2, '0')}-15`,
    gender: index % 2 ? 'Female' : 'Male',
    guardian: `Sample Guardian ${index + 1}`,
    contact: `sample.guardian${index + 1}@example.test`,
    address: `Sample Ward ${index % 5 + 1}, Kathmandu`,
}));
export const enrollments = students.map((student, index) => ({
    id: index + 1, studentId: student.id, session: '2083',
    class: academicClasses['2083'][Math.floor(index / 5)],
    section: index % 2 ? 'B' : 'A', roll: String(Math.floor(index % 5 / 2) + 1),
    status: index === 12 ? 'Inactive' : 'Active',
}));
enrollments.push({ id: 15, studentId: students[5].id, session: '2082', class: 'Class 9', section: 'A', roll: '1', status: 'Active' });
