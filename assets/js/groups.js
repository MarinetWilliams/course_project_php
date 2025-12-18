function openCreateModal() {
    document.getElementById('createGroupModal').classList.add('show');
    document.getElementById('createGroupForm').reset();
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.remove('show');
}

function openEditModal(groupId, name, description) {
    document.getElementById('edit_group_id').value = groupId;
    document.getElementById('edit_name').value = name;
    document.getElementById('edit_description').value = description || '';
    document.getElementById('editGroupModal').classList.add('show');
}

function deleteGroup(groupId) {
    if (confirm('Вы уверены, что хотите удалить эту группу?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="group_id" value="${groupId}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

function openManageUsersModal(groupId) {
    document.getElementById('manage_group_id').value = groupId;
    document.getElementById('manageUsersForm').reset();
    document.getElementById('manageUsersModal').classList.add('show');
    
    loadGroupUsers(groupId);
}

function loadGroupUsers(groupId) {
    fetch(`api/groups.php?id=${groupId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success && data.data && data.data.users) {
                const usersList = document.getElementById('groupUsersList');
                usersList.innerHTML = '<h4>Сотрудники в группе</h4>';
                
                if (data.data.users.length > 0) {
                    data.data.users.forEach(user => {
                        const userItem = document.createElement('div');
                        userItem.className = 'user-item';
                        userItem.innerHTML = `
                            <span>${user.full_name}</span>
                            <button type="button" class="btn btn-sm btn-secondary" onclick="removeUserFromGroup(${groupId}, ${user.id})">
                                Удалить
                            </button>
                        `;
                        usersList.appendChild(userItem);
                    });
                } else {
                    usersList.innerHTML += '<p style="color: var(--text-light);">В группе нет сотрудников</p>';
                }
            }
        })
        .catch(error => {
            console.error('Error loading group users:', error);
        });
}

function removeUserFromGroup(groupId, userId) {
    if (confirm('Удалить сотрудника из группы?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="remove_user">
            <input type="hidden" name="group_id" value="${groupId}">
            <input type="hidden" name="user_id" value="${userId}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

window.onclick = function(event) {
    const modals = document.querySelectorAll('.modal');
    modals.forEach(modal => {
        if (event.target === modal) {
            modal.classList.remove('show');
        }
    });
}

