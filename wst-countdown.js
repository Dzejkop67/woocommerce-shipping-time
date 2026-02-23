jQuery(document).ready(function ($) {
    function formatTime(seconds) {
        let days = Math.floor(seconds / 86400); 
        
        // Jeśli więcej niż 24h, pokazuj dni
        if (days >= 1) {
            let dayWord;
            if (days === 1) {
                dayWord = 'dnia';
            } else {
                dayWord = 'dni';
            }
            return `${days} ${dayWord}`;
        }
        
        // Poniżej 24h - standardowy format HH:MM:SS
        let hours = Math.floor(seconds / 3600);
        let minutes = Math.floor((seconds % 3600) / 60);
        let secs = seconds % 60;
        return `${hours.toString().padStart(2, '0')}:${minutes.toString().padStart(2, '0')}:${secs.toString().padStart(2, '0')}`;
    }
    
    function updateCountdown() {
        $('.wst-countdown').each(function () {
            let seconds = parseInt($(this).data('seconds'));
            if (seconds > 0) {
                $(this).text(formatTime(seconds));
                $(this).data('seconds', seconds - 1);
            }
        });
    }
    
    updateCountdown();
    setInterval(updateCountdown, 1000);
});