function openCreateModal() {
    document.getElementById('createModal').classList.add('show');
    document.getElementById('createTaskForm').reset();
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.remove('show');
}

function openEditModal(taskId) {
    fetch(`api/tasks.php?id=${taskId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const task = data.data;
                document.getElementById('edit_task_id').value = task.id;
                document.getElementById('edit_title').value = task.title;
                document.getElementById('edit_description').value = task.description || '';
                document.getElementById('edit_status').value = task.status;
                document.getElementById('edit_priority').value = task.priority;
                
                if (task.assigned_to) {
                    document.getElementById('edit_assigned_to').value = task.assigned_to;
                } else {
                    document.getElementById('edit_assigned_to').value = '';
                }
                
                if (task.due_date) {
                    const dueDate = new Date(task.due_date);
                    const localDate = new Date(dueDate.getTime() - dueDate.getTimezoneOffset() * 60000);
                    document.getElementById('edit_due_date').value = localDate.toISOString().slice(0, 16);
                } else {
                    document.getElementById('edit_due_date').value = '';
                }
                
                document.getElementById('editModal').classList.add('show');
            } else {
                alert('Ошибка: ' + (data.error || 'Не удалось загрузить данные задачи'));
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Ошибка при загрузке данных задачи');
        });
}

function createTask(event) {
    event.preventDefault();
    
    const form = event.target;
    const formData = new FormData(form);
    const data = {
        title: formData.get('title'),
        description: formData.get('description') || null,
        assigned_to: formData.get('assigned_to') || null,
        priority: formData.get('priority') || 'medium',
        due_date: formData.get('due_date') || null
    };
    
    fetch('api/tasks.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify(data)
    })
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                alert('Задача создана успешно');
                location.reload();
            } else {
                alert('Ошибка: ' + (result.error || 'Не удалось создать задачу'));
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Ошибка при создании задачи');
        });
}

function updateTask(event) {
    event.preventDefault();
    
    const form = event.target;
    const formData = new FormData(form);
    const data = {
        id: parseInt(formData.get('id')),
        title: formData.get('title'),
        description: formData.get('description') || null,
        status: formData.get('status'),
        priority: formData.get('priority'),
        due_date: formData.get('due_date') || null
    };
    
    if (formData.get('assigned_to')) {
        data.assigned_to = formData.get('assigned_to');
    }
    
    fetch('api/tasks.php', {
        method: 'PUT',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify(data)
    })
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                alert('Задача обновлена успешно');
                location.reload();
            } else {
                alert('Ошибка: ' + (result.error || 'Не удалось обновить задачу'));
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Ошибка при обновлении задачи');
        });
}

function deleteTask(id) {
    if (!confirm('Вы уверены, что хотите удалить эту задачу?')) {
        return;
    }
    
    fetch(`api/tasks.php?id=${id}`, {
        method: 'DELETE',
        headers: {
            'Content-Type': 'application/json'
        }
    })
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                alert('Задача удалена');
                location.reload();
            } else {
                alert('Ошибка: ' + (result.error || 'Не удалось удалить задачу'));
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Ошибка при удалении задачи');
        });
}

window.onclick = function(event) {
    const modals = document.querySelectorAll('.modal');
    modals.forEach(modal => {
        if (event.target == modal) {
            modal.classList.remove('show');
        }
    });
}

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        const modals = document.querySelectorAll('.modal.show');
        modals.forEach(modal => {
            modal.classList.remove('show');
        });
    }
});

