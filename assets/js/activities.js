function formatTime(seconds) {
    seconds = Math.max(0, parseInt(seconds));
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);
    if (hours > 0 && minutes > 0) {
        return hours + ' ч ' + minutes + ' мин';
    } else if (hours > 0) {
        return hours + ' ч';
    } else if (minutes > 0) {
        return minutes + ' мин';
    } else {
        return seconds + ' сек';
    }
}

function viewActivity(id) {
    fetch(`api/activities.php?id=${id}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const activity = data.data;
                const modal = document.getElementById('activityModal');
                const details = document.getElementById('activityDetails');
                
                const activityTypes = {
                    'development': 'Разработка',
                    'testing': 'Тестирование',
                    'meeting': 'Встреча',
                    'documentation': 'Документация',
                    'code_review': 'Code Review',
                    'debugging': 'Отладка',
                    'research': 'Исследование',
                    'other': 'Другое'
                };
                
                details.innerHTML = `
                    <div style="margin-bottom: 15px;">
                        <strong>ID:</strong> ${activity.id}
                    </div>
                    <div style="margin-bottom: 15px;">
                        <strong>Задача:</strong> ${activity.task_title || 'Задача удалена'} ${activity.task_id ? `(ID: ${activity.task_id})` : ''}
                    </div>
                    <div style="margin-bottom: 15px;">
                        <strong>Пользователь:</strong> ${activity.user_name || 'Удален'} ${activity.user_email ? `(${activity.user_email})` : ''}
                    </div>
                    <div style="margin-bottom: 15px;">
                        <strong>Тип списания:</strong> 
                        <span class="activity-type activity-type-${activity.activity_type}">
                            ${activityTypes[activity.activity_type] || activity.activity_type}
                        </span>
                    </div>
                    <div style="margin-bottom: 15px;">
                        <strong>Время:</strong> ${formatTime(activity.time_spent)}
                    </div>
                    <div style="margin-bottom: 15px;">
                        <strong>Описание:</strong>
                        <p style="margin-top: 5px; padding: 10px; background: #f5f5f5; border-radius: 6px;">
                            ${activity.description || 'Нет описания'}
                        </p>
                    </div>
                    <div style="margin-bottom: 15px;">
                        <strong>Дата/Время:</strong> ${new Date(activity.created_at).toLocaleString('ru-RU')}
                    </div>
                `;
                
                modal.style.display = 'block';
            } else {
                alert('Ошибка: ' + (data.error || 'Не удалось загрузить данные'));
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Ошибка при загрузке данных');
        });
}

function closeActivityModal() {
    document.getElementById('activityModal').style.display = 'none';
}

function deleteActivity(id) {
    if (!confirm('Вы уверены, что хотите удалить эту запись о списании времени?')) {
        return;
    }
    
    fetch(`api/activities.php?id=${id}`, {
        method: 'DELETE',
        headers: {
            'Content-Type': 'application/json'
        }
    })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('Запись удалена');
                location.reload();
            } else {
                alert('Ошибка: ' + (data.error || 'Не удалось удалить запись'));
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Ошибка при удалении записи');
        });
}

window.onclick = function(event) {
    const modal = document.getElementById('activityModal');
    if (event.target == modal) {
        modal.style.display = 'none';
    }
}

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeActivityModal();
    }
});
