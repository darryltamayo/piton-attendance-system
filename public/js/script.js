// PITON Attendance System — Main JavaScript

// Auto-dismiss alerts after 5 seconds
document.addEventListener('DOMContentLoaded', () => {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        if (!alert.style.display || alert.style.display === 'block') {
            setTimeout(() => {
                alert.style.transition = 'opacity .4s';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 400);
            }, 5000);
        }
    });
});

// Confirm delete helpers
function confirmDelete(msg) {
    return confirm(msg || 'Are you sure you want to delete this?');
}
