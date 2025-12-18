function formatTimeHoursMinutes(seconds) {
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

function updateActiveSessionDuration() {
    const durationElement = document.getElementById('activeSessionDuration');
    const cardElement = document.getElementById('activeSessionCard');
    
    if (!durationElement || !cardElement) {
        return;
    }
    
    if (typeof activeSessionStartTime === 'undefined') {
        return;
    }
    
    const currentTime = Math.floor(Date.now() / 1000);
    const duration = Math.max(0, currentTime - activeSessionStartTime);
    
    durationElement.textContent = formatTimeHoursMinutes(duration);
}

function updateWorkSessionsDuration() {
    const sessionDurations = document.querySelectorAll('.session-duration[data-session-active="true"]');
    
    sessionDurations.forEach(function(element) {
        const startTime = parseInt(element.getAttribute('data-session-start'));
        if (isNaN(startTime)) {
            return;
        }
        
        const currentTime = Math.floor(Date.now() / 1000);
        const duration = Math.max(0, currentTime - startTime);
        
        element.textContent = formatTimeHoursMinutes(duration);
    });
}

document.addEventListener('DOMContentLoaded', function() {
    const durationElement = document.getElementById('activeSessionDuration');
    
    if (durationElement) {
        updateActiveSessionDuration();
        setInterval(updateActiveSessionDuration, 1000);
    }
    
    const activeSessions = document.querySelectorAll('.session-duration[data-session-active="true"]');
    if (activeSessions.length > 0) {
        updateWorkSessionsDuration();
        setInterval(updateWorkSessionsDuration, 1000);
    }
});

