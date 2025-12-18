function openCreateRoleModal() {
    document.getElementById('createRoleModal').classList.add('show');
    document.getElementById('createRoleForm').reset();
}

function openEditRoleModal(roleId) {
    fetch(`api/roles.php?id=${roleId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const role = data.role;
                document.getElementById('edit_role_id').value = role.id;
                document.getElementById('edit_role_name').value = role.name;
                document.getElementById('edit_role_slug').value = role.slug;
                document.getElementById('edit_role_description').value = role.description || '';
                document.getElementById('editRoleModal').classList.add('show');
            } else {
                alert('Ошибка при загрузке роли: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Ошибка при загрузке роли');
        });
}

function openPermissionsModal(roleId) {
    fetch(`api/roles.php?id=${roleId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const role = data.role;
                document.getElementById('permissions_role_id').value = role.id;
                
                const checkboxes = document.querySelectorAll('#permissionsModal .permission-checkbox');
                checkboxes.forEach(cb => {
                    cb.checked = false;
                });
                
                role.permissions.forEach(perm => {
                    const checkbox = document.getElementById(`perm_${perm.id}`);
                    if (checkbox) {
                        checkbox.checked = true;
                    }
                });
                
                document.getElementById('permissionsModal').classList.add('show');
            } else {
                alert('Ошибка при загрузке роли: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Ошибка при загрузке роли');
        });
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.remove('show');
}

function createRole(event) {
    event.preventDefault();
    
    const formData = {
        name: document.getElementById('create_role_name').value.trim(),
        slug: document.getElementById('create_role_slug').value.trim(),
        description: document.getElementById('create_role_description').value.trim()
    };
    
    fetch('api/roles.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify(formData)
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('Роль успешно создана');
            location.reload();
        } else {
            alert('Ошибка: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Ошибка при создании роли');
    });
}

function updateRole(event) {
    event.preventDefault();
    
    const formData = {
        role_id: parseInt(document.getElementById('edit_role_id').value),
        name: document.getElementById('edit_role_name').value.trim(),
        slug: document.getElementById('edit_role_slug').value.trim(),
        description: document.getElementById('edit_role_description').value.trim()
    };
    
    fetch('api/roles.php', {
        method: 'PUT',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify(formData)
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('Роль успешно обновлена');
            location.reload();
        } else {
            alert('Ошибка: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Ошибка при обновлении роли');
    });
}

function updateRolePermissions(event) {
    event.preventDefault();
    
    const roleId = parseInt(document.getElementById('permissions_role_id').value);
    const checkboxes = document.querySelectorAll('#permissionsModal .permission-checkbox:checked');
    const permissionIds = Array.from(checkboxes).map(cb => parseInt(cb.value));
    
    fetch('api/roles.php', {
        method: 'PATCH',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify({
            role_id: roleId,
            permissions: permissionIds
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('Права успешно обновлены');
            location.reload();
        } else {
            alert('Ошибка: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Ошибка при обновлении прав');
    });
}

function deleteRole(roleId) {
    if (!confirm('Вы уверены, что хотите удалить эту роль? Пользователи с этой ролью потеряют соответствующие права.')) {
        return;
    }
    
    fetch(`api/roles.php?id=${roleId}`, {
        method: 'DELETE'
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('Роль успешно удалена');
            location.reload();
        } else {
            alert('Ошибка: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Ошибка при удалении роли');
    });
}

document.addEventListener('click', function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.classList.remove('show');
    }
});

