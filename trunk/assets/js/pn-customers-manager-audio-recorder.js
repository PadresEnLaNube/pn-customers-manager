/**
 * PN Customers Manager — Audio recorder field.
 *
 * Behaviour for the Forms 'audio_recorder' field: microphone
 * recording with the MediaRecorder API, a live visualizer and
 * timer, playback of the recorded clip, and storage of the audio
 * as base64 in the field's hidden "<id>_audio_data" input so it is
 * submitted with the form.
 *
 * Transcription limit: the plugin currently exposes NO server
 * endpoint for transcribing these form recordings (the localized
 * pn_customers_manager_audio_recorder_vars carries an AJAX URL and
 * a nonce, but no AJAX action in the plugin consumes them). The
 * Transcribe button therefore fires the jQuery event
 * 'pn-cm:audio-recorder-transcribe' on the recorder wrapper with
 * { blob, base64, vars, setTranscription, setError } so an
 * integration can provide the call; when nothing handles it, the
 * field shows the localized processing error instead of pretending
 * a transcription happened.
 *
 * @since 1.2.267 (file restored: it was enqueued by the Forms class
 *        but never shipped in the package.)
 */
(function ($) {
  'use strict';

  function i18n(key, fallback) {
    if (typeof window.pn_customers_manager_i18n !== 'undefined' && window.pn_customers_manager_i18n[key]) {
      return window.pn_customers_manager_i18n[key];
    }
    return fallback;
  }

  function initRecorder(wrapper) {
    var $wrapper = $(wrapper);
    if ($wrapper.data('pn-cm-ar-init')) {
      return;
    }
    $wrapper.data('pn-cm-ar-init', true);

    var $scope = $wrapper.parent();
    var $status = $scope.find('.pn-customers-manager-recording-status').first();
    var $startBtn = $wrapper.find('.pn-customers-manager-start-recording');
    var $stopBtn = $wrapper.find('.pn-customers-manager-stop-recording');
    var $playBtn = $wrapper.find('.pn-customers-manager-play-audio');
    var $stopAudioBtn = $wrapper.find('.pn-customers-manager-stop-audio');
    var $visualizer = $wrapper.find('.pn-customers-manager-audio-recorder-visualizer');
    var canvas = $wrapper.find('.pn-customers-manager-audio-canvas').get(0);
    var $timer = $wrapper.find('.pn-customers-manager-audio-recorder-timer');
    var $time = $wrapper.find('.pn-customers-manager-recording-time');
    var $transcribeControls = $wrapper.find('.pn-customers-manager-audio-transcription-controls');
    var $transcribeBtn = $wrapper.find('.pn-customers-manager-transcribe-audio');
    var $clearBtn = $wrapper.find('.pn-customers-manager-clear-transcription');
    var $loading = $wrapper.find('.pn-customers-manager-audio-transcription-loading');
    var $textarea = $wrapper.find('.pn-customers-manager-transcription-textarea');
    var $errorBox = $wrapper.find('.pn-customers-manager-audio-transcription-error');
    var $errorMsg = $wrapper.find('.pn-customers-manager-error-message');
    var $successBox = $wrapper.find('.pn-customers-manager-audio-transcription-success');
    var $successMsg = $wrapper.find('.pn-customers-manager-success-message');
    var $audioData = $wrapper.find('input[type="hidden"][name$="_audio_data"]');

    var mediaRecorder = null;
    var mediaStream = null;
    var audioChunks = [];
    var audioBlob = null;
    var audioUrl = '';
    var player = null;
    var audioContext = null;
    var analyser = null;
    var rafId = null;
    var timerId = null;
    var seconds = 0;

    function setStatus(text) {
      if ($status.length) {
        $status.text(text);
      }
    }

    function showError(text) {
      $errorMsg.text(text || '');
      $errorBox.removeClass('pn-customers-manager-display-none-soft').show();
      $successBox.addClass('pn-customers-manager-display-none-soft').hide();
    }

    function showSuccess(text) {
      $successMsg.text(text || '');
      $successBox.removeClass('pn-customers-manager-display-none-soft').show();
      $errorBox.addClass('pn-customers-manager-display-none-soft').hide();
    }

    function hideMessages() {
      $errorBox.addClass('pn-customers-manager-display-none-soft').hide();
      $successBox.addClass('pn-customers-manager-display-none-soft').hide();
    }

    function formatTime(totalSeconds) {
      var m = Math.floor(totalSeconds / 60);
      var s = totalSeconds % 60;
      return (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
    }

    function startTimer() {
      seconds = 0;
      $time.text('00:00');
      $timer.show();
      timerId = window.setInterval(function () {
        seconds++;
        $time.text(formatTime(seconds));
      }, 1000);
    }

    function stopTimer() {
      if (timerId) {
        window.clearInterval(timerId);
        timerId = null;
      }
    }

    function drawVisualizer() {
      if (!canvas || !analyser) {
        return;
      }
      var ctx = canvas.getContext('2d');
      var data = new Uint8Array(analyser.frequencyBinCount);
      var draw = function () {
        rafId = window.requestAnimationFrame(draw);
        analyser.getByteFrequencyData(data);
        ctx.fillStyle = '#f9fafb';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.fillStyle = '#b91c1c';
        var barWidth = 4;
        var x = 0;
        for (var i = 0; i < data.length && x < canvas.width; i += 4) {
          var h = (data[i] / 255) * canvas.height;
          ctx.fillRect(x, canvas.height - h, barWidth - 1, h);
          x += barWidth;
        }
      };
      draw();
    }

    function stopVisualizer() {
      if (rafId) {
        window.cancelAnimationFrame(rafId);
        rafId = null;
      }
    }

    function releaseStream() {
      if (mediaStream) {
        mediaStream.getTracks().forEach(function (track) { track.stop(); });
        mediaStream = null;
      }
      if (audioContext) {
        audioContext.close();
        audioContext = null;
        analyser = null;
      }
    }

    $startBtn.on('click', function () {
      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || typeof MediaRecorder === 'undefined') {
        showError(i18n('microphone_error', 'Error: Could not access microphone'));
        return;
      }
      hideMessages();
      navigator.mediaDevices.getUserMedia({ audio: true })
        .then(function (stream) {
          mediaStream = stream;
          audioChunks = [];
          audioBlob = null;
          if (audioUrl) {
            URL.revokeObjectURL(audioUrl);
            audioUrl = '';
          }
          $audioData.val('');

          try {
            audioContext = new (window.AudioContext || window.webkitAudioContext)();
            analyser = audioContext.createAnalyser();
            audioContext.createMediaStreamSource(stream).connect(analyser);
          } catch (e) {
            analyser = null;
          }

          mediaRecorder = new MediaRecorder(stream);
          mediaRecorder.ondataavailable = function (ev) {
            if (ev.data && ev.data.size) {
              audioChunks.push(ev.data);
            }
          };
          mediaRecorder.onstop = function () {
            stopTimer();
            stopVisualizer();
            releaseStream();
            audioBlob = new Blob(audioChunks, { type: mediaRecorder.mimeType || 'audio/webm' });
            audioUrl = URL.createObjectURL(audioBlob);
            var reader = new FileReader();
            reader.onloadend = function () {
              $audioData.val(reader.result || '');
            };
            reader.readAsDataURL(audioBlob);
            $startBtn.show();
            $stopBtn.hide();
            $playBtn.show();
            $transcribeControls.removeClass('pn-customers-manager-display-none-soft').show();
            setStatus(i18n('recording_stopped', 'Recording stopped. Ready to play or transcribe.'));
          };
          mediaRecorder.start();
          $startBtn.hide();
          $stopBtn.show();
          $playBtn.hide();
          $stopAudioBtn.hide();
          $visualizer.show();
          startTimer();
          setStatus(i18n('recording', 'Recording...'));
        })
        .catch(function () {
          showError(i18n('microphone_error', 'Error: Could not access microphone'));
          setStatus(i18n('ready_to_record', 'Ready to record'));
        });
    });

    $stopBtn.on('click', function () {
      if (mediaRecorder && mediaRecorder.state !== 'inactive') {
        mediaRecorder.stop();
      }
    });

    $playBtn.on('click', function () {
      if (!audioUrl) {
        return;
      }
      if (!player) {
        player = new Audio();
        player.addEventListener('ended', function () {
          $playBtn.show();
          $stopAudioBtn.hide();
        });
      }
      player.src = audioUrl;
      player.play();
      $playBtn.hide();
      $stopAudioBtn.show();
    });

    $stopAudioBtn.on('click', function () {
      if (player) {
        player.pause();
        player.currentTime = 0;
      }
      $playBtn.show();
      $stopAudioBtn.hide();
    });

    $clearBtn.on('click', function () {
      $textarea.val('');
      hideMessages();
    });

    $transcribeBtn.on('click', function () {
      if (!audioBlob) {
        showError(i18n('no_audio_to_transcribe', 'No audio to transcribe'));
        return;
      }
      hideMessages();
      var handled = false;
      var api = {
        blob: audioBlob,
        base64: $audioData.val(),
        vars: window.pn_customers_manager_audio_recorder_vars || {},
        setTranscription: function (text) {
          handled = true;
          $loading.hide();
          if (text) {
            $textarea.val(text);
            showSuccess(i18n('transcription_completed', 'Transcription completed'));
          } else {
            showError(i18n('no_transcription_received', 'No transcription received from server'));
          }
        },
        setError: function (message) {
          handled = true;
          $loading.hide();
          showError(message || i18n('transcription_error', 'Error in transcription'));
        }
      };
      $loading.show();
      $wrapper.trigger('pn-cm:audio-recorder-transcribe', [api]);
      // No server endpoint exists in the plugin for this field (see
      // the file header): if no integration handled the event, say
      // so instead of leaving the loader spinning forever.
      window.setTimeout(function () {
        if (!handled) {
          $loading.hide();
          showError(i18n('processing_error', 'Error processing audio'));
        }
      }, 1500);
    });
  }

  $(function () {
    $('.pn-customers-manager-audio-recorder-wrapper').each(function () {
      initRecorder(this);
    });
  });
})(jQuery);
