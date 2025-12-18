let allRoles = [];

document.addEventListener('DOMContentLoaded', function() {
    loadRoles();
});

function loadRoles() {
    fetch('api/roles.php')
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                allRoles = data.roles;
            }
        })
        .catch(error => {
            console.error('Error loading roles:', error);
        });
}

function openCreateModal() {
    document.getElementById('createModal').classList.add('show');
    document.getElementById('createUserForm').reset();
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.remove('show');
}

function openEditModal(userId) {
    fetch(`api/users.php?id=${userId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const user = data.user;
                document.getElementById('edit_user_id').value = user.id;
                document.getElementById('edit_username').value = user.username;
                document.getElementById('edit_email').value = user.email;
                document.getElementById('edit_full_name').value = user.full_name;
                document.getElementById('edit_status').value = user.status;
                document.getElementById('editModal').classList.add('show');
            } else {
                alert('Ошибка при загрузке данных пользователя');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Ошибка при загрузке данных');
        });
}

function openRolesModal(userId) {
    document.getElementById('roles_user_id').value = userId;
    
    fetch(`api/user_roles.php?user_id=${userId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const userRoleIds = data.roles.map(r => r.id);
                const rolesList = document.getElementById('rolesList');
                rolesList.innerHTML = '';
                
                allRoles.forEach(role => {
                    const item = document.createElement('div');
                    item.className = 'role-checkbox-item';
                    
                    const checkbox = document.createElement('input');
                    checkbox.type = 'checkbox';
                    checkbox.id = `role_${role.id}`;
                    checkbox.value = role.id;
                    checkbox.checked = userRoleIds.includes(role.id);
                    
                    const label = document.createElement('label');
                    label.htmlFor = `role_${role.id}`;
                    label.innerHTML = `${role.name}${role.is_system ? ' <small>(системная)</small>' : ''}`;
                    
                    item.appendChild(checkbox);
                    item.appendChild(label);
                    rolesList.appendChild(item);
                });
                
                document.getElementById('rolesModal').classList.add('show');
            } else {
                alert('Ошибка при загрузке ролей пользователя');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Ошибка при загрузке данных');
        });
}

function createUser(event) {
    event.preventDefault();
    
    const formData = {
        username: document.getElementById('create_username').value.trim(),
        email: document.getElementById('create_email').value.trim(),
        full_name: document.getElementById('create_full_name').value.trim(),
        password: document.getElementById('create_password').value,
        status: document.getElementById('create_status').value
    };
    
    fetch('api/users.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify(formData)
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('Пользователь успешно создан');
            closeModal('createModal');
            location.reload();
        } else {
            alert('Ошибка: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Ошибка при создании пользователя');
    });
}

function updateUser(event) {
    event.preventDefault();
    
    const formData = {
        user_id: parseInt(document.getElementById('edit_user_id').value),
        email: document.getElementById('edit_email').value.trim(),
        full_name: document.getElementById('edit_full_name').value.trim(),
        status: document.getElementById('edit_status').value
    };
    
    fetch('api/users.php', {
        method: 'PUT',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify(formData)
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('Пользователь успешно обновлен');
            closeModal('editModal');
            location.reload();
        } else {
            alert('Ошибка: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Ошибка при обновлении пользователя');
    });
}

function updateUserRoles(event) {
    event.preventDefault();
    
    const userId = parseInt(document.getElementById('roles_user_id').value);
    const checkboxes = document.querySelectorAll('#rolesList input[type="checkbox"]:checked');
    const roleIds = Array.from(checkboxes).map(cb => parseInt(cb.value));
    
    fetch('api/user_roles.php', {
        method: 'PUT',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify({
            user_id: userId,
            role_ids: roleIds
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('Роли успешно обновлены');
            closeModal('rolesModal');
            location.reload();
        } else {
            alert('Ошибка: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Ошибка при обновлении ролей');
    });
}

function deleteUser(userId) {
    if (!confirm('Вы уверены, что хотите заблокировать этого пользователя? Пользователь не сможет войти в систему.')) {
        return;
    }
    
    fetch(`api/users.php?id=${userId}`, {
        method: 'DELETE'
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('Пользователь успешно заблокирован');
            location.reload();
        } else {
            alert('Ошибка: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Ошибка при удалении пользователя');
    });
}

window.onclick = function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.classList.remove('show');
    }
}

