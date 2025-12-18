function addComment(event) {
    event.preventDefault();
    
    const form = event.target;
    const formData = new FormData(form);
    const comment = formData.get('comment');
    
    const urlParams = new URLSearchParams(window.location.search);
    const taskId = urlParams.get('id');
    
    fetch('api/task_comments.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify({
            task_id: parseInt(taskId),
            comment: comment
        })
    })
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                location.reload();
            } else {
                alert('Ошибка: ' + (result.error || 'Не удалось добавить комментарий'));
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Ошибка при добавлении комментария');
        });
}

function openEditModal() {
    document.getElementById('editModal').classList.add('show');
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.remove('show');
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

function deleteTask() {
    if (!confirm('Вы уверены, что хотите удалить эту задачу?')) {
        return;
    }
    
    const urlParams = new URLSearchParams(window.location.search);
    const taskId = urlParams.get('id');
    
    fetch(`api/tasks.php?id=${taskId}`, {
        method: 'DELETE',
        headers: {
            'Content-Type': 'application/json'
        }
    })
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                alert('Задача удалена');
                window.location.href = 'tasks.php';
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

