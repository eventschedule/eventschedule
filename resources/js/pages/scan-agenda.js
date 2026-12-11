// The agenda scanner (resources/views/event/scan-agenda.blade.php: the camera, a picture of a printed
// agenda read into parts by the AI, the parts edited and saved on the event), moved out of the
// page's inline <script> into the Vite build (lane I, the inline script budget: the stage-A recipe
// of docs/REFACTOR_PLAN.md F1, a verbatim relocation). One Vue app (the global build, which the
// page loads in its head) over #scan-agenda-app.
//
// What the server wrote into the old inline code (the events to choose from, the one chosen, the
// prompt, the three agenda settings, two addresses, the page's token and ten sentences) is ONE
// nonce'd data island printed where the script was, window.ScanAgendaConfig, read where it was
// read. The app's template was a template literal written by the server (its words, and the event
// picker component, are Blade): it is resources/views/event/partials/scan-agenda-template.blade.php,
// verbatim, and its rendered text is the island's `template`, the same string the literal made
// (it held no backslash, `${` or backtick, so the literal changed nothing in it).
//
// Load order is part of the behaviour. The page names this module on the request
// (`page_vite_entries`) and layouts/app prints it in the head, ahead of public/js/searchable-select.js
// and resources/js/app.js, so it runs once the page is parsed and registers its DOMContentLoaded
// listener, still before the event and after the Vue build in the head. Its names were the
// listener's own.

const ScanAgendaConfig = window.ScanAgendaConfig;

document.addEventListener('DOMContentLoaded', function() {
    const { createApp, ref, computed, nextTick } = Vue;

    const app = createApp({
        setup() {
            const state = ref('camera'); // camera, loading, editing
            const events = ref(ScanAgendaConfig.events);
            const selectedEventId = ref(ScanAgendaConfig.selectedEventId);
            if (!selectedEventId.value && events.value.length > 0) {
                selectedEventId.value = events.value[0].id;
            }
            const aiPrompt = ref(ScanAgendaConfig.aiPrompt);
            const saveAsDefault = ref(false);
            const editingPrompt = ref(false);
            const showTimes = ref(ScanAgendaConfig.showTimes);
            const showDescription = ref(ScanAgendaConfig.showDescription);
            const saveAgendaImage = ref(ScanAgendaConfig.saveAgendaImage);
            const parts = ref([]);
            const capturedImageUrl = ref('');
            const errorMessage = ref('');

            const cameraError = ref('');
            const cameraErrorType = ref(''); // 'permission', 'not_found', 'in_use', 'unknown'
            const isMobile = ref(/Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent));
            const videoEl = ref(null);
            const canvasEl = ref(null);
            const cameras = ref([]);
            const selectedCameraId = ref('');
            const cameraStarted = ref(false);
            const showCameraModal = ref(false);
            const selectCameraLabel = ScanAgendaConfig.t.selectCamera;
            let stream = null;

            const selectedCameraLabel = computed(() => {
                const cam = cameras.value.find(c => c.deviceId === selectedCameraId.value);
                return cam ? (cam.label || selectCameraLabel) : '';
            });

            const selectedEventName = computed(() => {
                const ev = events.value.find(e => e.id === selectedEventId.value);
                return ev ? ev.name + (ev.starts_at ? ' - ' + ev.starts_at : '') : '';
            });

            const hasEvents = computed(() => events.value.length > 0);

            function requestCameraAccess() {
                cameraError.value = '';
                navigator.mediaDevices.getUserMedia({ video: true })
                    .then(tempStream => {
                        tempStream.getTracks().forEach(t => t.stop());
                        return navigator.mediaDevices.enumerateDevices();
                    })
                    .then(devices => {
                        cameras.value = devices.filter(d => d.kind === 'videoinput');
                        if (cameras.value.length === 0) {
                            cameraError.value = ScanAgendaConfig.t.cameraError;
                            return;
                        }
                        const savedCameraId = localStorage.getItem('scanAgendaSelectedCamera');
                        const savedCamera = savedCameraId ? cameras.value.find(c => c.deviceId === savedCameraId) : null;
                        localStorage.setItem('scanAgendaCameraGranted', '1');
                        if (cameras.value.length === 1) {
                            selectedCameraId.value = cameras.value[0].deviceId;
                            startCamera(cameras.value[0].deviceId);
                        } else if (savedCamera) {
                            selectedCameraId.value = savedCamera.deviceId;
                            startCamera(savedCamera.deviceId);
                        } else {
                            showCameraModal.value = true;
                        }
                    })
                    .catch(err => {
                        console.error('Camera error:', err);
                        handleCameraError(err);
                        localStorage.removeItem('scanAgendaCameraGranted');
                    });
            }

            function startCamera(deviceId) {
                cameraError.value = '';
                const constraints = deviceId
                    ? { video: { deviceId: { exact: deviceId } } }
                    : { video: { facingMode: 'environment' } };
                navigator.mediaDevices.getUserMedia(constraints).then(s => {
                    stream = s;
                    cameraStarted.value = true;
                    nextTick(() => {
                        if (videoEl.value) {
                            videoEl.value.srcObject = stream;
                        }
                    });
                }).catch(err => {
                    console.error('Camera error:', err);
                    handleCameraError(err);
                });
            }

            function handleCameraError(err) {
                const errorName = err.name || '';
                if (errorName === 'NotAllowedError' || errorName === 'PermissionDeniedError') {
                    cameraErrorType.value = 'permission';
                    cameraError.value = ScanAgendaConfig.t.cameraNeedAccess;
                } else if (errorName === 'NotFoundError' || errorName === 'DevicesNotFoundError') {
                    cameraErrorType.value = 'not_found';
                    cameraError.value = ScanAgendaConfig.t.cameraNotFound;
                } else if (errorName === 'NotReadableError' || errorName === 'TrackStartError') {
                    cameraErrorType.value = 'in_use';
                    cameraError.value = ScanAgendaConfig.t.cameraInUse;
                } else {
                    cameraErrorType.value = 'unknown';
                    cameraError.value = ScanAgendaConfig.t.cameraSomethingWrong;
                }
            }

            function retryCameraAccess() {
                cameraError.value = '';
                cameraErrorType.value = '';
                requestCameraAccess();
            }

            function switchCamera(deviceId) {
                selectedCameraId.value = deviceId;
                localStorage.setItem('scanAgendaSelectedCamera', deviceId);
                stopCamera();
                startCamera(deviceId);
            }

            function selectCameraFromModal(deviceId) {
                showCameraModal.value = false;
                if (deviceId === selectedCameraId.value) return;
                selectedCameraId.value = deviceId;
                localStorage.setItem('scanAgendaSelectedCamera', deviceId);
                stopCamera();
                startCamera(deviceId);
            }

            function changeCamera() {
                showCameraModal.value = true;
            }

            function stopCamera() {
                if (stream) {
                    stream.getTracks().forEach(t => t.stop());
                    stream = null;
                }
            }

            function captureAndParse() {
                if (!selectedEventId.value) return;

                const video = videoEl.value;
                const canvas = canvasEl.value;
                if (!video || !canvas) return;

                canvas.width = video.videoWidth;
                canvas.height = video.videoHeight;
                canvas.getContext('2d').drawImage(video, 0, 0);

                stopCamera();
                state.value = 'loading';
                errorMessage.value = '';

                if (saveAgendaImage.value) {
                    capturedImageUrl.value = canvas.toDataURL('image/jpeg', 0.85);
                }

                canvas.toBlob(function(blob) {
                    const formData = new FormData();
                    formData.append('parts_image', blob, 'agenda.jpg');
                    if (aiPrompt.value) {
                        formData.append('ai_prompt', aiPrompt.value);
                    }
                    if (saveAsDefault.value) {
                        formData.append('save_ai_prompt_default', '1');
                    }
                    if (saveAgendaImage.value) {
                        formData.append('save_agenda_image', '1');
                    }
                    formData.append('event_id', selectedEventId.value);

                    fetch(ScanAgendaConfig.parseUrl, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': ScanAgendaConfig.csrf,
                            'Accept': 'application/json',
                        },
                        body: formData,
                    })
                    .then(r => {
                        if (r.status === 429) throw new Error(ScanAgendaConfig.t.aiRateLimit);
                        if (!r.ok) throw new Error('Request failed');
                        return r.json();
                    })
                    .then(data => {
                        if (data.error) {
                            errorMessage.value = data.error;
                            state.value = 'camera';
                            cameraStarted.value = false;
                            return;
                        }
                        const partsArray = Array.isArray(data) ? data : (data.parts || []);
                        parts.value = partsArray.map(p => ({
                            name: p.name || '',
                            description: p.description || '',
                            start_time: p.start_time || '',
                            end_time: p.end_time || '',
                        }));
                        if (parts.value.length === 0) {
                            errorMessage.value = ScanAgendaConfig.t.noEventsFound;
                            if (!saveAgendaImage.value) {
                                state.value = 'camera';
                                cameraStarted.value = false;
                                return;
                            }
                        }
                        state.value = 'editing';
                    })
                    .catch(err => {
                        console.error('Parse error:', err);
                        errorMessage.value = err.message || ScanAgendaConfig.t.eventParsingFailed;
                        state.value = 'camera';
                        cameraStarted.value = false;
                    });
                }, 'image/jpeg', 0.85);
            }

            function addPart() {
                parts.value.push({ name: '', description: '', start_time: '', end_time: '' });
            }

            function removePart(index) {
                parts.value.splice(index, 1);
            }

            const dragIndex = ref(null);
            const dropTargetIndex = ref(null);

            function onDragStart(index) {
                dragIndex.value = index;
            }

            function onDragOver(index, event) {
                event.preventDefault();
                if (dragIndex.value === null) return;
                const rect = event.currentTarget.getBoundingClientRect();
                const midpoint = rect.top + rect.height / 2;
                const target = event.clientY < midpoint ? index : index + 1;
                if (target === dragIndex.value || target === dragIndex.value + 1) {
                    dropTargetIndex.value = null;
                } else {
                    dropTargetIndex.value = target;
                }
            }

            function onDrop() {
                if (dragIndex.value === null || dropTargetIndex.value === null) {
                    dragIndex.value = null;
                    dropTargetIndex.value = null;
                    return;
                }
                const item = parts.value.splice(dragIndex.value, 1)[0];
                const insertAt = dropTargetIndex.value > dragIndex.value ? dropTargetIndex.value - 1 : dropTargetIndex.value;
                parts.value.splice(insertAt, 0, item);
                dragIndex.value = null;
                dropTargetIndex.value = null;
            }

            function onDragEnd() {
                dragIndex.value = null;
                dropTargetIndex.value = null;
            }

            function onContainerDragOver(event) {
                if (dragIndex.value === null || parts.value.length === 0) return;
                const container = event.currentTarget;
                const firstChild = container.children[0];
                if (firstChild) {
                    const rect = firstChild.getBoundingClientRect();
                    if (event.clientY < rect.top + rect.height / 2) {
                        if (0 !== dragIndex.value && 0 !== dragIndex.value + 1) {
                            dropTargetIndex.value = 0;
                        } else {
                            dropTargetIndex.value = null;
                        }
                    }
                }
            }

            function saveParts() {
                if (parts.value.length === 0) {
                    const ev = events.value.find(e => e.id === selectedEventId.value);
                    if (ev && ev.view_url) {
                        window.location.href = ev.view_url + '#gp-agenda';
                    }
                    return;
                }

                state.value = 'loading';
                errorMessage.value = '';

                const partsToSend = parts.value.map(p => ({
                    name: p.name,
                    description: showDescription.value ? p.description : '',
                    start_time: showTimes.value ? p.start_time : '',
                    end_time: showTimes.value ? p.end_time : ''
                }));

                fetch(ScanAgendaConfig.saveUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': ScanAgendaConfig.csrf,
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        event_id: selectedEventId.value,
                        parts: partsToSend,
                    }),
                })
                .then(r => {
                    if (!r.ok) throw new Error('Request failed');
                    return r.json();
                })
                .then(data => {
                    if (data.error) {
                        errorMessage.value = data.error;
                        state.value = 'editing';
                        return;
                    }
                    if (data.view_url) {
                        window.location.href = data.view_url + '#gp-agenda';
                    } else {
                        window.location.href = data.edit_url;
                    }
                })
                .catch(err => {
                    console.error('Save error:', err);
                    errorMessage.value = ScanAgendaConfig.t.anErrorOccurred;
                    state.value = 'editing';
                });
            }

            function cancelEditing() {
                parts.value = [];
                capturedImageUrl.value = '';
                state.value = 'camera';
                cameraStarted.value = false;
            }

            function scanAnother() {
                parts.value = [];
                capturedImageUrl.value = '';
                state.value = 'camera';
                cameraStarted.value = false;
            }

            const dropdownOpen = ref(false);

            function toggleDropdown() {
                dropdownOpen.value = !dropdownOpen.value;
            }

            function closeDropdown() {
                dropdownOpen.value = false;
            }

            function onEventChange(eventId) {
                selectedEventId.value = eventId;
                closeDropdown();
            }

            function handleClickOutside(e) {
                const el = document.getElementById('event-selector-dropdown');
                if (el && !el.contains(e.target)) {
                    closeDropdown();
                }
            }

            function handleEscape(e) {
                if (e.key === 'Escape') {
                    closeDropdown();
                }
            }

            document.addEventListener('click', handleClickOutside);
            document.addEventListener('keydown', handleEscape);

            const selectedEvent = computed(() => {
                return events.value.find(e => e.id === selectedEventId.value) || null;
            });

            // Auto-start camera if permission was previously granted
            if (localStorage.getItem('scanAgendaCameraGranted')) {
                requestCameraAccess();
            }

            return {
                state, events, selectedEventId, selectedEvent, aiPrompt, saveAsDefault,
                editingPrompt, showTimes, showDescription, saveAgendaImage,
                parts, capturedImageUrl, errorMessage, cameraError, cameraErrorType, isMobile,
                videoEl, canvasEl, selectedEventName, hasEvents,
                cameras, selectedCameraId, cameraStarted, selectCameraLabel,
                showCameraModal, selectedCameraLabel,
                dragIndex, dropTargetIndex, onDragStart, onDragOver, onDrop, onDragEnd, onContainerDragOver,
                dropdownOpen, toggleDropdown, closeDropdown,
                requestCameraAccess, startCamera, switchCamera, retryCameraAccess,
                captureAndParse, addPart, removePart,
                saveParts, cancelEditing, scanAnother, onEventChange,
                selectCameraFromModal, changeCamera,
            };
        },
        template: ScanAgendaConfig.template
    });

    app.mount('#scan-agenda-app');
});
