function updatePeriodFields() {
    const periodSelect = document.getElementById('period');
    const customGroup1 = document.getElementById('customPeriodGroup');
    const customGroup2 = document.getElementById('customPeriodGroup2');
    
    if (periodSelect.value === 'custom') {
        customGroup1.style.display = 'block';
        customGroup2.style.display = 'block';
    } else {
        customGroup1.style.display = 'none';
        customGroup2.style.display = 'none';
    }
}

function showDayDetails(date) {
    const userId = document.getElementById('timesheetForm').dataset.userId || '';
    fetch(`api/timesheet_day.php?date=${date}&user_id=${userId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const modal = document.getElementById('dayDetailsModal');
                const content = document.getElementById('dayDetailsContent');
                
                let html = `<p><strong>Дата:</strong> ${data.date}</p>`;
                html += `<p><strong>Отработано:</strong> ${data.total_hours} ч</p>`;
                
                if (data.activities && data.activities.length > 0) {
                    html += '<table class="day-details-table"><thead><tr><th>Задача</th><th>Тип</th><th>Время</th><th>Описание</th></tr></thead><tbody>';
                    data.activities.forEach(act => {
                        html += `<tr>
                            <td>${act.task_title || 'Удалена'}</td>
                            <td>${act.activity_type_name}</td>
                            <td>${act.time_formatted}</td>
                            <td>${act.description || '-'}</td>
                        </tr>`;
                    });
                    html += '</tbody></table>';
                } else {
                    html += '<p>Нет списаний за этот день</p>';
                }
                
                content.innerHTML = html;
                modal.classList.add('show');
            } else {
                alert('Ошибка при загрузке данных');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Ошибка при загрузке данных');
        });
}

function closeDayDetails() {
    document.getElementById('dayDetailsModal').classList.remove('show');
}

window.onclick = function(event) {
    const modal = document.getElementById('dayDetailsModal');
    if (event.target == modal) {
        modal.classList.remove('show');
    }
}

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeDayDetails();
        closeAddWorklogModal();
    }
});

function openAddWorklogModal(date) {
    const modal = document.getElementById('addWorklogModal');
    if (date) {
        document.getElementById('worklog_date').value = date;
    } else {
        document.getElementById('worklog_date').value = '';
    }
    modal.classList.add('show');
}

function closeAddWorklogModal() {
    document.getElementById('addWorklogModal').classList.remove('show');
    document.getElementById('addWorklogForm').reset();
    document.getElementById('worklog_date').value = '';
}

function addWorklog(event) {
    event.preventDefault();
    
    const form = event.target;
    const formData = new FormData(form);
    
    const hours = parseInt(formData.get('hours')) || 0;
    const minutes = parseInt(formData.get('minutes')) || 0;
    const totalSeconds = (hours * 3600) + (minutes * 60);
    
    if (totalSeconds === 0) {
        alert('Укажите время больше 0');
        return;
    }
    
    const data = {
        task_id: parseInt(formData.get('task_id')),
        activity_type: formData.get('activity_type'),
        time_spent: totalSeconds,
        description: formData.get('description') || null,
        user_id: parseInt(formData.get('user_id'))
    };
    
    if (formData.get('date')) {
        data.date = formData.get('date');
    }
    
    fetch('api/activities.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify(data)
    })
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                alert('Списание времени добавлено');
                location.reload();
            } else {
                alert('Ошибка: ' + (result.error || 'Не удалось добавить списание'));
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Ошибка при добавлении списания');
        });
}
