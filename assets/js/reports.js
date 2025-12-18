function round(value, decimals) {
    return Number(Math.round(value + 'e' + decimals) + 'e-' + decimals);
}

function updatePeriodFields() {
    const periodSelect = document.getElementById('period');
    const customPeriodGroup = document.getElementById('customPeriodGroup');
    const customPeriodGroup2 = document.getElementById('customPeriodGroup2');
    
    if (periodSelect && periodSelect.value === 'custom') {
        if (customPeriodGroup) customPeriodGroup.style.display = 'block';
        if (customPeriodGroup2) customPeriodGroup2.style.display = 'block';
    } else {
        if (customPeriodGroup) customPeriodGroup.style.display = 'none';
        if (customPeriodGroup2) customPeriodGroup2.style.display = 'none';
    }
}

function initCharts() {
    console.log('initCharts called');
    console.log('Chart available:', typeof window.Chart !== 'undefined');
    console.log('userStatistics:', window.userStatistics);
    
    if (!window.Chart) {
        console.error('Chart.js is not loaded!');
        return;
    }
    
    if (!window.userStatistics || Object.keys(window.userStatistics).length === 0) {
        console.log('No user statistics available');
        return;
    }
    
    const stats = window.userStatistics;
    
    const canvas1 = document.getElementById('activitiesByTypeChart');
    const canvas2 = document.getElementById('activitiesByTypeBarChart');
    
    if (canvas1 && canvas2) {
        if (stats.activities_by_type && Object.keys(stats.activities_by_type).length > 0) {
        const activitiesData = stats.activities_by_type;
        const labels = [];
        const data = [];
        const colors = [
            '#667eea', '#764ba2', '#f093fb', '#4facfe',
            '#43e97b', '#fa709a', '#fee140', '#30cfd0'
        ];
        
        Object.keys(activitiesData).forEach((type, index) => {
            const timeInHours = round((stats.activities_by_type[type].time || 0) / 3600, 2);
            if (timeInHours > 0) {
                const typeName = window.activityTypeNames && window.activityTypeNames[type] ? window.activityTypeNames[type] : type;
                labels.push(typeName);
                data.push(timeInHours);
            }
        });
        
        if (labels.length === 0 || data.length === 0) {
            console.log('No valid data for activities charts (all values are 0)');
            return;
        }
        
        console.log('Creating activitiesByTypeChart with data:', { labels, data });
        new Chart(canvas1, {
            type: 'doughnut',
            data: {
                labels: labels,
                datasets: [{
                    data: data,
                    backgroundColor: colors.slice(0, labels.length),
                    borderWidth: 2,
                    borderColor: '#fff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: {
                        position: 'bottom'
                    },
                    title: {
                        display: true,
                        text: 'Распределение времени по типам (часы)'
                    }
                }
            }
        });
        
        console.log('Creating activitiesByTypeBarChart');
        new Chart(canvas2, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Часы',
                    data: data,
                    backgroundColor: colors.slice(0, labels.length),
                    borderColor: colors.slice(0, labels.length),
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: {
                        display: false
                    },
                    title: {
                        display: true,
                        text: 'Время по типам списаний'
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Часы'
                        }
                    }
                }
            }
        });
        } else {
            console.log('No activities data available for charts');
        }
    }
    
    const canvas3 = document.getElementById('tasksByStatusChart');
    if (canvas3) {
        if (stats.tasks_by_status && Object.keys(stats.tasks_by_status).length > 0) {
        const tasksData = stats.tasks_by_status;
        const labels = [];
        const data = [];
        const colors = {
            'pending': '#ffc107',
            'in_progress': '#2196f3',
            'completed': '#4caf50',
            'cancelled': '#f44336'
        };
        
        Object.keys(tasksData).forEach(status => {
            const count = tasksData[status] || 0;
            if (count > 0) {
                const statusName = window.taskStatusNames && window.taskStatusNames[status] ? window.taskStatusNames[status] : status;
                labels.push(statusName);
                data.push(count);
            }
        });
        
        if (labels.length === 0 || data.length === 0) {
            console.log('No valid data for tasksByStatusChart (all values are 0)');
            return;
        }
        
        console.log('Creating tasksByStatusChart with data:', { labels, data });
        new Chart(canvas3, {
            type: 'pie',
            data: {
                labels: labels,
                datasets: [{
                    data: data,
                    backgroundColor: Object.keys(tasksData).map(s => colors[s] || '#999'),
                    borderWidth: 2,
                    borderColor: '#fff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: {
                        position: 'bottom'
                    },
                    title: {
                        display: true,
                        text: 'Распределение задач по статусам'
                    }
                }
            }
        });
        } else {
            console.log('No tasks data available for charts');
        }
    }
    
    const canvas4 = document.getElementById('dailyActivityChart');
    if (canvas4) {
        if (stats.daily_stats && stats.daily_stats.length > 0) {
        
        const dailyData = stats.daily_stats.slice().reverse();
        const labels = [];
        const sessionsData = [];
        const timeData = [];
        
        dailyData.forEach(d => {
            if (d.date) {
                const date = new Date(d.date);
                if (!isNaN(date.getTime())) {
                    labels.push(date.toLocaleDateString('ru-RU', { day: '2-digit', month: '2-digit' }));
                    sessionsData.push(parseInt(d.sessions_count) || 0);
                    timeData.push(round((parseInt(d.total_seconds) || 0) / 3600, 2));
                }
            }
        });
        
        if (labels.length === 0 || sessionsData.length === 0 || timeData.length === 0) {
            console.log('No valid data for dailyActivityChart');
            return;
        }
        
        console.log('Creating dailyActivityChart with data:', { labels, sessionsData, timeData });
        new Chart(canvas4, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'Количество сессий',
                        data: sessionsData,
                        borderColor: '#667eea',
                        backgroundColor: 'rgba(102, 126, 234, 0.1)',
                        yAxisID: 'y',
                        tension: 0.4
                    },
                    {
                        label: 'Время (часы)',
                        data: timeData,
                        borderColor: '#764ba2',
                        backgroundColor: 'rgba(118, 75, 162, 0.1)',
                        yAxisID: 'y1',
                        tension: 0.4
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                interaction: {
                    mode: 'index',
                    intersect: false
                },
                plugins: {
                    title: {
                        display: true,
                        text: 'Активность по дням'
                    },
                    legend: {
                        position: 'top'
                    }
                },
                scales: {
                    y: {
                        type: 'linear',
                        display: true,
                        position: 'left',
                        title: {
                            display: true,
                            text: 'Сессии'
                        }
                    },
                    y1: {
                        type: 'linear',
                        display: true,
                        position: 'right',
                        title: {
                            display: true,
                            text: 'Часы'
                        },
                        grid: {
                            drawOnChartArea: false
                        }
                    }
                }
            }
        });
        } else {
            console.log('No daily stats data available for charts');
        }
    }
}

document.addEventListener('DOMContentLoaded', function() {
    updatePeriodFields();
    
    if (typeof Chart === 'undefined') {
        console.error('Chart.js is not loaded! Waiting...');
        setTimeout(function() {
            if (typeof Chart !== 'undefined') {
                console.log('Chart.js loaded, initializing charts');
                initCharts();
            } else {
                console.error('Chart.js failed to load');
            }
        }, 1000);
    } else {
        console.log('Chart.js is available, initializing charts');
        initCharts();
    }
});

