{{-- The agenda scanner's Vue template (event/scan-agenda), rendered into the page's island as
     ScanAgendaConfig.template. It was the template literal of the page's script, line for line; the
     newline the literal began with is put back by the island, because a rendered view's leading
     whitespace is trimmed. --}}
<div>
    <!-- No events message -->
    <div v-if="!hasEvents" class="text-center py-12">
        <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
        </svg>
        <p class="mt-4 text-gray-500 dark:text-gray-400">{{ __('messages.no_suitable_events') }}</p>
    </div>

    <div v-else>
        <!-- Event selector -->
        <div class="mb-4">
            <x-event-selector />
        </div>

        <!-- Error message -->
        <div v-if="errorMessage" class="mb-4 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-red-700 dark:text-red-400 text-sm">
            @{{ errorMessage }}
        </div>

        <!-- Camera view -->
        <div v-if="state === 'camera'">
            <!-- Camera Error Card -->
            <div v-if="cameraError" class="ap-card border border-gray-200 rounded-xl p-6 shadow-sm">
                <div class="text-center">
                    <!-- Camera icon with X overlay -->
                    <div class="relative inline-block mb-4">
                        <div class="w-16 h-16 bg-gray-100 dark:bg-gray-700 rounded-full flex items-center justify-center">
                            <svg class="w-8 h-8 text-gray-400 dark:text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                        </div>
                        <div style="width: 20px; height: 20px; min-width: 20px; min-height: 20px;" class="absolute -bottom-1 -right-1 bg-red-500 rounded-full flex items-center justify-center">
                            <svg class="w-3 h-3 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </div>
                    </div>

                    <!-- Heading -->
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">@{{ cameraError }}</h3>

                    <!-- Help text based on error type -->
                    <p v-if="cameraErrorType === 'permission'" class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                        {{ __('messages.camera_need_access_help') }}
                    </p>
                    <p v-else-if="cameraErrorType === 'not_found'" class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                        {{ __('messages.camera_not_found_help') }}
                    </p>
                    <p v-else-if="cameraErrorType === 'in_use'" class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                        {{ __('messages.camera_in_use_help') }}
                    </p>
                    <p v-else class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                        {{ __('messages.camera_something_wrong_help') }}
                    </p>
                </div>

                <!-- Fix steps (only for permission error) -->
                <div v-if="cameraErrorType === 'permission'" class="mt-6 space-y-0">
                    <!-- Desktop instructions -->
                    <div v-if="!isMobile" class="divide-y divide-gray-200 dark:divide-gray-700 border border-gray-200 dark:border-gray-700 rounded-lg overflow-hidden">
                        <div class="flex items-start gap-3 p-3 bg-gray-50 dark:bg-gray-700/50">
                            <span class="flex-shrink-0 w-6 h-6 bg-[var(--brand-button-bg)] text-white rounded-full flex items-center justify-center text-xs font-bold">1</span>
                            <span class="text-sm text-gray-700 dark:text-gray-300">{{ __('messages.camera_fix_step1') }}</span>
                        </div>
                        <div class="flex items-start gap-3 p-3 bg-gray-50 dark:bg-gray-700/50">
                            <span class="flex-shrink-0 w-6 h-6 bg-[var(--brand-button-bg)] text-white rounded-full flex items-center justify-center text-xs font-bold">2</span>
                            <span class="text-sm text-gray-700 dark:text-gray-300">{{ __('messages.camera_fix_step2') }}</span>
                        </div>
                        <div class="flex items-start gap-3 p-3 bg-gray-50 dark:bg-gray-700/50">
                            <span class="flex-shrink-0 w-6 h-6 bg-[var(--brand-button-bg)] text-white rounded-full flex items-center justify-center text-xs font-bold">3</span>
                            <span class="text-sm text-gray-700 dark:text-gray-300">{{ __('messages.camera_fix_step3') }}</span>
                        </div>
                    </div>
                    <!-- Mobile instructions -->
                    <div v-else class="divide-y divide-gray-200 dark:divide-gray-700 border border-gray-200 dark:border-gray-700 rounded-lg overflow-hidden">
                        <div class="flex items-start gap-3 p-3 bg-gray-50 dark:bg-gray-700/50">
                            <span class="flex-shrink-0 w-6 h-6 bg-[var(--brand-button-bg)] text-white rounded-full flex items-center justify-center text-xs font-bold">1</span>
                            <span class="text-sm text-gray-700 dark:text-gray-300">{{ __('messages.camera_fix_step1_mobile') }}</span>
                        </div>
                        <div class="flex items-start gap-3 p-3 bg-gray-50 dark:bg-gray-700/50">
                            <span class="flex-shrink-0 w-6 h-6 bg-[var(--brand-button-bg)] text-white rounded-full flex items-center justify-center text-xs font-bold">2</span>
                            <span class="text-sm text-gray-700 dark:text-gray-300">{{ __('messages.camera_fix_step2_mobile') }}</span>
                        </div>
                        <div class="flex items-start gap-3 p-3 bg-gray-50 dark:bg-gray-700/50">
                            <span class="flex-shrink-0 w-6 h-6 bg-[var(--brand-button-bg)] text-white rounded-full flex items-center justify-center text-xs font-bold">3</span>
                            <span class="text-sm text-gray-700 dark:text-gray-300">{{ __('messages.camera_fix_step3_mobile') }}</span>
                        </div>
                    </div>
                </div>

                <!-- Try Again button -->
                <div class="mt-6 text-center">
                    <button @click="retryCameraAccess" class="inline-flex items-center justify-center gap-2 px-4 py-3 text-base bg-gradient-to-b from-[var(--brand-button-bg-light)] to-[var(--brand-button-bg)] border border-transparent rounded-lg font-semibold text-white shadow-sm transition-all duration-200 hover:from-[var(--brand-button-bg)] hover:to-[var(--brand-button-bg-hover)] hover:scale-105 hover:shadow-lg focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] focus:ring-offset-2 dark:focus:ring-offset-gray-800 disabled:bg-gray-400 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:scale-100 disabled:hover:shadow-sm">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                        </svg>
                        {{ __('messages.camera_try_again') }}
                    </button>
                </div>
            </div>
            <div v-else-if="!cameraStarted" class="text-center py-12">
                <button v-if="!showCameraModal" @click="requestCameraAccess" class="inline-flex items-center justify-center gap-2 px-4 py-3 text-base bg-gradient-to-b from-[var(--brand-button-bg-light)] to-[var(--brand-button-bg)] border border-transparent rounded-lg font-semibold text-white shadow-sm transition-all duration-200 hover:from-[var(--brand-button-bg)] hover:to-[var(--brand-button-bg-hover)] hover:scale-105 hover:shadow-lg focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] focus:ring-offset-2 dark:focus:ring-offset-gray-800 disabled:bg-gray-400 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:scale-100 disabled:hover:shadow-sm">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                    {{ __('messages.start_camera') }}
                </button>

                <!-- Camera selection modal (before camera starts) -->
                <div v-if="showCameraModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm" @click.self="showCameraModal = false">
                    <div class="bg-white dark:bg-gray-800 rounded-xl shadow-xl mx-4 w-full max-w-sm overflow-hidden">
                        <div class="px-5 pt-5 pb-3">
                            <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">{{ __('messages.select_camera') }}</h3>
                        </div>
                        <div class="px-3 pb-4">
                            <button v-for="cam in cameras" :key="cam.deviceId" @click="selectCameraFromModal(cam.deviceId)"
                                class="w-full flex items-center gap-3 px-3 py-3 text-start rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors">
                                <svg class="w-5 h-5 text-gray-400 dark:text-gray-500 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                                <span class="flex-1 text-sm text-gray-900 dark:text-gray-100">@{{ cam.label || selectCameraLabel }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <div v-else class="relative">
                <video ref="videoEl" autoplay playsinline class="w-full min-h-[40vh] object-cover rounded-lg bg-black"></video>
                <canvas ref="canvasEl" class="hidden"></canvas>
                <div class="absolute bottom-4 left-0 right-0 flex justify-center">
                    <button @click="captureAndParse" :disabled="!selectedEventId"
                        class="w-16 h-16 bg-white rounded-full border-4 border-gray-300 shadow-lg hover:bg-gray-100 focus:outline-none focus:ring-4 focus:ring-[var(--brand-blue)] disabled:opacity-50 transition-colors">
                        <span class="sr-only">{{ __('messages.capture_photo') }}</span>
                    </button>
                </div>

                <!-- Camera selection modal -->
                <div v-if="showCameraModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm" @click.self="showCameraModal = false">
                    <div class="bg-white dark:bg-gray-800 rounded-xl shadow-xl mx-4 w-full max-w-sm overflow-hidden">
                        <div class="px-5 pt-5 pb-3">
                            <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">{{ __('messages.select_camera') }}</h3>
                        </div>
                        <div class="px-3 pb-4">
                            <button v-for="cam in cameras" :key="cam.deviceId" @click="selectCameraFromModal(cam.deviceId)"
                                class="w-full flex items-center gap-3 px-3 py-3 text-start rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                                :class="cam.deviceId === selectedCameraId ? 'bg-gray-50 dark:bg-gray-700/50' : ''">
                                <svg class="w-5 h-5 text-gray-400 dark:text-gray-500 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                                <span class="flex-1 text-sm text-gray-900 dark:text-gray-100">@{{ cam.label || selectCameraLabel }}</span>
                                <svg v-if="cam.deviceId === selectedCameraId" class="w-5 h-5 text-[var(--brand-blue)] flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Buttons row below preview -->
            <div v-if="cameraStarted" class="mt-3 grid gap-2" :class="cameras.length > 1 ? 'grid-cols-2' : 'grid-cols-1'">
                <button v-if="cameras.length > 1" @click="changeCamera" class="text-sm font-medium text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)] border border-[var(--brand-blue)] rounded-lg px-3 py-2">
                    {{ __('messages.change_camera') }}
                </button>
                <button @click="editingPrompt = !editingPrompt" class="text-sm font-medium text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)] border border-[var(--brand-blue)] rounded-lg px-3 py-2">
                    {{ __('messages.edit_prompt') }}
                </button>
            </div>

            <!-- Save image checkbox and AI prompt display -->
            <div v-if="cameraStarted && !editingPrompt" class="mt-3 flex items-center justify-between">
                <label class="flex items-center text-sm text-gray-600 dark:text-gray-400">
                    <input type="checkbox" v-model="saveAgendaImage" class="rounded border-gray-300 dark:border-gray-600 text-[var(--brand-blue)] shadow-sm focus:ring-[var(--brand-blue)] me-2">
                    {{ __('messages.save_agenda_image') }}
                </label>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    <span v-if="aiPrompt">@{{ aiPrompt }}</span>
                    <span v-else class="italic">{{ __('messages.no_prompt_set') }}</span>
                </p>
            </div>

            <!-- AI Prompt editing -->
            <div v-if="cameraStarted && editingPrompt" class="mt-3">
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('messages.ai_agenda_prompt') }}</label>
                <textarea v-model="aiPrompt" rows="2" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 shadow-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] text-sm" placeholder="{{ __('messages.ai_agenda_prompt_placeholder') }}"></textarea>
                <div class="flex items-center justify-between mt-2">
                    <label class="flex items-center text-sm text-gray-600 dark:text-gray-400">
                        <input type="checkbox" v-model="saveAsDefault" class="rounded border-gray-300 dark:border-gray-600 text-[var(--brand-blue)] shadow-sm focus:ring-[var(--brand-blue)] me-2">
                        {{ __('messages.save_as_default') }}
                    </label>
                    <button @click="editingPrompt = false" class="text-sm font-medium text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)] whitespace-nowrap border border-[var(--brand-blue)] rounded-lg px-4 py-2">{{ __('messages.done') }}</button>
                </div>
            </div>
        </div>

        <!-- Loading state -->
        <div v-if="state === 'loading'" class="text-center py-16">
            <svg class="animate-spin mx-auto h-10 w-10 text-[var(--brand-blue)]" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
            </svg>
            <p class="mt-4 text-gray-500 dark:text-gray-400">{{ __('messages.parsing_image') }}</p>
        </div>

        <!-- Editing parts -->
        <div v-if="state === 'editing'">
            <div v-if="capturedImageUrl" class="mb-4">
                <img :src="capturedImageUrl" class="w-full rounded-lg border border-gray-200 dark:border-gray-700" />
            </div>
            <div :class="showAllFields ? 'space-y-3' : 'space-y-1'" class="mb-24">
                <!-- Compact layout (name only) -->
                <div @dragover.prevent="onContainerDragOver($event)" @drop="onDrop()" class="space-y-3">
                    <div v-for="(part, index) in parts" :key="index"
                        draggable="true"
                        @dragstart="onDragStart(index)"
                        @dragover="onDragOver(index, $event)"
                        @drop="onDrop()"
                        @dragend="onDragEnd"
                        :class="{ 'opacity-50': dragIndex === index }"
                        :style="{ marginTop: dropTargetIndex === index && dragIndex !== null && dragIndex !== index ? '3rem' : '', transition: 'margin 150ms ease' }"
                        class="ap-card border border-gray-200 rounded-lg p-4 shadow-sm">
                        <div class="flex items-start gap-2">
                            <div class="cursor-grab text-gray-400 dark:text-gray-500 pt-2">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 16 16">
                                    <circle cx="5.5" cy="3.5" r="1.5"/>
                                    <circle cx="10.5" cy="3.5" r="1.5"/>
                                    <circle cx="5.5" cy="8" r="1.5"/>
                                    <circle cx="10.5" cy="8" r="1.5"/>
                                    <circle cx="5.5" cy="12.5" r="1.5"/>
                                    <circle cx="10.5" cy="12.5" r="1.5"/>
                                </svg>
                            </div>
                            <div class="flex-1 space-y-2">
                                <input v-model="part.name" type="text" placeholder="{{ __('messages.name') }}" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 shadow-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] text-sm font-medium">
                                <textarea v-if="showDescription" v-model="part.description" rows="2" placeholder="{{ __('messages.description') }}" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 shadow-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] text-sm"></textarea>
                                <div v-if="showTimes" class="flex gap-2">
                                    <input v-model="part.start_time" type="text" placeholder="{{ __('messages.start_time') }}" class="w-1/2 rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 shadow-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] text-sm">
                                    <input v-model="part.end_time" type="text" placeholder="{{ __('messages.end_time') }}" class="w-1/2 rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 shadow-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] text-sm">
                                </div>
                            </div>
                            <button @click="removePart(index)" class="self-stretch rounded-lg border border-red-300 dark:border-red-700 px-3 text-red-400 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-900/20 transition-colors" title="{{ __('messages.remove') }}">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                    </div>
                </div>

                <button @click="addPart" class="w-full py-3 px-2 border-2 border-dashed border-gray-300 dark:border-gray-600 rounded-lg text-sm text-gray-500 dark:text-gray-400 hover:border-gray-400 dark:hover:border-gray-500 hover:text-gray-600 dark:hover:text-gray-300 transition-colors">
                    + {{ __('messages.add') }}
                </button>

            </div>

            <!-- Floating save/cancel bar -->
            <div class="ap-foot-bar bg-white dark:bg-gray-800 border-t border-gray-200 dark:border-gray-700 p-4 z-40 shadow-lg" style="padding-bottom: max(1rem, env(safe-area-inset-bottom));">
                <div class="flex gap-3 justify-center max-w-lg mx-auto">
                    <button @click="cancelEditing" class="ap-secondary-btn inline-flex items-center justify-center px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg font-semibold text-base text-gray-900 dark:text-gray-100 transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] focus:ring-offset-2 dark:focus:ring-offset-gray-800">
                        {{ __('messages.retake') }}
                    </button>
                    <button @click="saveParts" class="inline-flex items-center justify-center gap-2 px-4 py-3 text-base bg-gradient-to-b from-[var(--brand-button-bg-light)] to-[var(--brand-button-bg)] border border-transparent rounded-lg font-semibold text-white shadow-sm transition-all duration-200 hover:from-[var(--brand-button-bg)] hover:to-[var(--brand-button-bg-hover)] hover:scale-105 hover:shadow-lg focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] focus:ring-offset-2 dark:focus:ring-offset-gray-800 disabled:bg-gray-400 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:scale-100 disabled:hover:shadow-sm">
                        {{ __('messages.save') }}
                    </button>
                </div>
            </div>
        </div>

    </div>
</div>
