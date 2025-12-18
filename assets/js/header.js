function toggleMenu() {
    const nav = document.getElementById('mainNav');
    const burger = document.getElementById('burgerMenu');
    
    if (nav && burger) {
        nav.classList.toggle('active');
        burger.classList.toggle('active');
        
        if (nav.classList.contains('active')) {
            document.body.classList.add('menu-open');
            document.body.style.overflow = 'hidden';
        } else {
            document.body.classList.remove('menu-open');
            document.body.style.overflow = '';
        }
    }
}

document.addEventListener('click', function(event) {
    const nav = document.getElementById('mainNav');
    const burger = document.getElementById('burgerMenu');
    
    if (nav && burger && nav.classList.contains('active')) {
        if (!nav.contains(event.target) && !burger.contains(event.target)) {
            nav.classList.remove('active');
            burger.classList.remove('active');
            document.body.classList.remove('menu-open');
            document.body.style.overflow = '';
        }
    }
});

document.addEventListener('DOMContentLoaded', function() {
    const navLinks = document.querySelectorAll('.nav-link');
    navLinks.forEach(link => {
        link.addEventListener('click', function() {
            if (window.innerWidth <= 1024) {
                const nav = document.getElementById('mainNav');
                const burger = document.getElementById('burgerMenu');
                if (nav && burger) {
                    nav.classList.remove('active');
                    burger.classList.remove('active');
                }
            }
        });
    });
});

