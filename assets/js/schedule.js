document.addEventListener('DOMContentLoaded', function() {
    const dayTypeSelects = document.querySelectorAll('.day-type-select');
    
    dayTypeSelects.forEach(function(select) {
        select.addEventListener('change', function() {
            const row = this.closest('tr');
            const hoursInput = row.querySelector('.hours-input');
            
            if (this.value === '0') {
                hoursInput.disabled = true;
                hoursInput.value = '0';
            } else {
                hoursInput.disabled = false;
            }
        });
    });
});

function updateUserSelect() {
    const groupId = document.getElementById('group_id')?.value;
    const userIdSelect = document.getElementById('user_id');
    
    if (groupId) {
        fetch(`api/groups.php?id=${groupId}`)
            .then(response => response.json())
            .then(data => {
                if (data.success && data.data && data.data.users) {
                    userIdSelect.innerHTML = '<option value="">Выберите сотрудника</option>';
                    data.data.users.forEach(user => {
                        const option = document.createElement('option');
                        option.value = user.id;
                        option.textContent = user.full_name;
                        userIdSelect.appendChild(option);
                    });
                    userIdSelect.required = false;
                }
            })
            .catch(error => {
                console.error('Error loading group users:', error);
            });
    } else {
        userIdSelect.required = true;
    }
}

function clearDay(date) {
    if (confirm('Сбросить настройки для этого дня? Будет использовано значение по умолчанию.')) {
        document.getElementById('clearDayDate').value = date;
        document.getElementById('clearDayForm').submit();
    }
}

