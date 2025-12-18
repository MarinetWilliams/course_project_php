document.addEventListener('DOMContentLoaded', function() {
    const togglePasswordButtons = document.querySelectorAll('.toggle-password');
    
    togglePasswordButtons.forEach(button => {
        button.addEventListener('click', function() {
            const formGroup = this.closest('.form-group');
            const input = formGroup ? formGroup.querySelector('input[type="password"], input[type="text"]') : null;
            if (input) {
                if (input.type === 'password') {
                    input.type = 'text';
                    this.setAttribute('aria-label', 'Скрыть пароль');
                } else {
                    input.type = 'password';
                    this.setAttribute('aria-label', 'Показать пароль');
                }
            }
        });
    });
    
    const loginForm = document.getElementById('loginForm');
    if (loginForm) {
        loginForm.addEventListener('submit', function(e) {
            const username = document.getElementById('username').value.trim();
            const password = document.getElementById('password').value;
            
            if (!username || !password) {
                e.preventDefault();
                showError('Заполните все поля');
                return false;
            }
            
            const submitBtn = this.querySelector('button[type="submit"]');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Вход...';
            }
        });
    }
    
    const registerForm = document.getElementById('registerForm');
    if (registerForm) {
        registerForm.addEventListener('submit', function(e) {
            const password = document.getElementById('password').value;
            const passwordConfirm = document.getElementById('password_confirm').value;
            const username = document.getElementById('username').value.trim();
            const email = document.getElementById('email').value.trim();
            const fullName = document.getElementById('full_name').value.trim();
            
            if (!username || !email || !password || !fullName) {
                e.preventDefault();
                showError('Заполните все поля');
                return false;
            }
            
            if (password.length < 6) {
                e.preventDefault();
                showError('Пароль должен содержать минимум 6 символов');
                return false;
            }
            
            if (password !== passwordConfirm) {
                e.preventDefault();
                showError('Пароли не совпадают');
                return false;
            }
            
            if (!isValidEmail(email)) {
                e.preventDefault();
                showError('Некорректный email адрес');
                return false;
            }
            
            const submitBtn = this.querySelector('button[type="submit"]');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Регистрация...';
            }
        });
        
        const passwordInput = document.getElementById('password');
        const passwordConfirmInput = document.getElementById('password_confirm');
        
        if (passwordInput && passwordConfirmInput) {
            passwordConfirmInput.addEventListener('input', function() {
                if (this.value && passwordInput.value !== this.value) {
                    this.setCustomValidity('Пароли не совпадают');
                } else {
                    this.setCustomValidity('');
                }
            });
        }
    }
    
    function showError(message) {
        const existingAlert = document.querySelector('.alert-error');
        if (existingAlert) {
            existingAlert.textContent = message;
            return;
        }
        
        const alert = document.createElement('div');
        alert.className = 'alert alert-error';
        alert.textContent = message;
        
        const form = document.querySelector('.auth-form');
        if (form && form.parentElement) {
            form.parentElement.insertBefore(alert, form);
            
            setTimeout(() => {
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 300);
            }, 5000);
        }
    }
    
    function isValidEmail(email) {
        const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return re.test(email);
    }
    
    const urlParams = new URLSearchParams(window.location.search);
    const message = urlParams.get('message');
    if (message === 'logout_success') {
        showSuccess('Вы успешно вышли из системы');
    }
    
    function showSuccess(message) {
        const alert = document.createElement('div');
        alert.className = 'alert alert-success';
        alert.textContent = message;
        
        const form = document.querySelector('.auth-form');
        if (form && form.parentElement) {
            form.parentElement.insertBefore(alert, form);
            
            setTimeout(() => {
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 300);
            }, 3000);
        }
    }
});

