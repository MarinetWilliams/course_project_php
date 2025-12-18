document.addEventListener('DOMContentLoaded', function() {
    const passwordForm = document.getElementById('passwordForm');
    
    if (passwordForm) {
        passwordForm.addEventListener('submit', function(event) {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            if (newPassword !== confirmPassword) {
                event.preventDefault();
                alert('Пароли не совпадают');
                return false;
            }
            
            if (newPassword.length < 6) {
                event.preventDefault();
                alert('Пароль должен содержать минимум 6 символов');
                return false;
            }
        });
    }
});

