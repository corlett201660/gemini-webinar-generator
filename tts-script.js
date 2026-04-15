jQuery(document).ready(function($) {
    'use strict';

    const ttsControls = $('#gwg-tts-controls');
    if (!ttsControls.length || !('speechSynthesis' in window)) {
        return;
    }

    const playBtn = $('#gwg-tts-play'), pauseBtn = $('#gwg-tts-pause'), rewindBtn = $('#gwg-tts-rewind');
    const stopBtn = $('#gwg-tts-stop'), loopBtn = $('#gwg-tts-loop'), timerEl = $('#gwg-tts-timer');
    
    let utterance = null, isLooping = false, speechState = 'idle';
    let timerInterval = null, remainingDuration = 0, pauseTime = 0;
    const WPM = 160;

    function updateUI() {
        if (speechState === 'playing') {
            playBtn.hide();
            pauseBtn.show().html('<i class="fas fa-pause"></i> Pause');
            rewindBtn.show();
            stopBtn.show();
        } else if (speechState === 'paused') {
            playBtn.hide();
            pauseBtn.show().html('<i class="fas fa-play"></i> Resume');
            rewindBtn.show();
            stopBtn.show();
        } else { // idle
            playBtn.show();
            pauseBtn.hide();
            rewindBtn.hide();
            stopBtn.hide();
            timerEl.hide();
            $('.speaking-sentence').removeClass('speaking-sentence');
            clearInterval(timerInterval);
        }
    }
    
    function startTimer(duration) {
        clearInterval(timerInterval);
        timerEl.show();
        let countdown = duration;
        
        const update = () => {
            const minutes = Math.floor(countdown / 60);
            const seconds = Math.floor(countdown % 60).toString().padStart(2, '0');
            timerEl.text(`-${minutes}:${seconds}`);
        };

        update(); // Initial display
        timerInterval = setInterval(() => {
            countdown = Math.max(0, countdown - 1);
            update();
            if (countdown <= 0) clearInterval(timerInterval);
        }, 1000);
    }

    function gatherText() {
        let text = '';
        $('.script-text .dialogue').each(function() {
            let clone = $(this).clone();
            clone.find('.presenter-cue-inline').remove();
            text += clone.text() + ' ';
        });
        return text.trim();
    }

    function startSpeech() {
        if (speechState === 'paused') {
            speechSynthesis.resume();
            startTimer(remainingDuration); // Resume timer
            speechState = 'playing';
            updateUI();
            return;
        }

        speechSynthesis.cancel(); // Cancel any previous speech
        const textToSpeak = gatherText();
        if (textToSpeak === '') { alert('No dialogue found to read.'); return; }
        
        utterance = new SpeechSynthesisUtterance(textToSpeak);
        const wordCount = textToSpeak.split(/\s+/).length;
        remainingDuration = (wordCount / WPM) * 60;
        startTimer(remainingDuration);

        let charIndex = 0;
        const sentenceElements = Array.from($('.sentence'));
        const sentenceMap = sentenceElements.map(span => { const start = charIndex; charIndex += $(span).text().length; return { span, start }; });

        utterance.onboundary = event => {
            if (event.name !== 'word') return;
            $('.speaking-sentence').removeClass('speaking-sentence');
            for (let i = sentenceMap.length - 1; i >= 0; i--) {
                if (event.charIndex >= sentenceMap[i].start) {
                    $(sentenceMap[i].span).addClass('speaking-sentence');
                    break;
                }
            }
        };

        utterance.onend = () => {
            if (isLooping) {
                startSpeech();
            } else {
                speechState = 'idle';
                updateUI();
            }
        };

        utterance.onerror = (event) => {
            console.error('Speech synthesis error', event);
            speechState = 'idle';
            updateUI();
        };

        speechSynthesis.speak(utterance);
        speechState = 'playing';
        updateUI();
    }
    
    function stopSpeech() {
        speechSynthesis.cancel();
        speechState = 'idle';
        updateUI();
    }
    
    function pauseSpeech() {
        clearInterval(timerInterval); // Pause the timer
        // Calculate remaining time
        const elapsedTime = (Date.now() - pauseTime) / 1000;
        remainingDuration = Math.max(0, remainingDuration - elapsedTime);
        speechSynthesis.pause();
        speechState = 'paused';
        updateUI();
    }

    playBtn.on('click', startSpeech);
    pauseBtn.on('click', function() {
        if (speechState === 'playing') {
            pauseTime = Date.now();
            pauseSpeech();
        } else if (speechState === 'paused') {
            startSpeech(); // This is effectively resume
        }
    });
    rewindBtn.on('click', startSpeech); // Simplified: just start over
    stopBtn.on('click', stopSpeech);
    loopBtn.on('click', function() {
        isLooping = !isLooping;
        $(this).toggleClass('active', isLooping).attr('title', isLooping ? 'Looping On' : 'Looping Off');
    });
    $(window).on('beforeunload', stopSpeech);
});
