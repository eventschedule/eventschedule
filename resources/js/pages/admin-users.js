// The platform admin's Users page script (/admin/users, resources/views/admin/users.blade.php),
// moved out of the page's inline <script> into the Vite build (lane I, the inline script budget: the
// stage-A recipe of docs/REFACTOR_PLAN.md F1, a verbatim relocation). The page's charts and the
// Organizers / All switch over the sign-up trend.
//
// What the server wrote into the old inline code (the words, the counts, the trend's series, the
// sources a sign-up named, the funnel) is ONE nonce'd data island the page prints where the script
// was, window.AdminUsersConfig, read where it was read; each `@if` around a chart is a test of the
// island, which carries that chart's numbers only where the page drew its canvas.
//
// Load order is part of the behaviour. The page names this module on the request
// (`page_vite_entries`) and layouts/app prints it in the head, ahead of public/js/searchable-select.js
// and resources/js/app.js, so it runs once the page is parsed, after every inline script (Chart.js
// among them) and before those two. initCharts() was a global of a classic script and is the
// module's own name now: nothing else names it (the analytics and revenue pages have their own). It
// tested `document.readyState === 'loading'`, true for an inline script in the body, so it waited for
// DOMContentLoaded; a module runs at 'interactive', so it draws at once, a moment earlier, from the
// same DOM and the theme the head already set.

const AdminUsersConfig = window.AdminUsersConfig;

        function initCharts() {
            if (typeof Chart === 'undefined') {
                setTimeout(initCharts, 50);
                return;
            }

            // The portal's own palette, read from its tokens. This used to ask the operating
            // system whether it was dark, so a light portal on a dark machine drew its charts
            // with black gridlines; and a hex could not follow the six palettes.
            const apStyle = getComputedStyle(document.documentElement);
            const apColor = (token, fallback) => {
                const value = apStyle.getPropertyValue(token).trim();
                return value ? 'rgb(' + value.split(/\s+/).join(', ') + ')' : fallback;
            };
            const isDarkMode = document.documentElement.classList.contains('dark');

            const textColor = apColor('--ap-ink-3', isDarkMode ? '#9CA3AF' : '#6B7280');
            const gridColor = apColor('--ap-border', isDarkMode ? '#2d2d30' : '#E5E7EB');
            const brandBlue = getComputedStyle(document.documentElement).getPropertyValue('--brand-blue').trim();
            // One blue for the main series, the same blue at half strength beside it and grey for
            // the third: the token is a hex in every palette.
            const blueHalf = /^#[0-9a-f]{6}$/i.test(brandBlue) ? brandBlue + '80' : brandBlue;
            const quietInk = apColor('--ap-ink-4', isDarkMode ? '#6B7280' : '#9CA3AF');

            // Signup Method Donut Chart
            const signupMethodCtx = document.getElementById('signupMethodChart').getContext('2d');
            new Chart(signupMethodCtx, {
                type: 'doughnut',
                data: {
                    labels: [AdminUsersConfig.labels.email, AdminUsersConfig.labels.google, AdminUsersConfig.labels.hybrid],
                    datasets: [{
                        data: [AdminUsersConfig.counts.email, AdminUsersConfig.counts.google, AdminUsersConfig.counts.hybrid],
                        backgroundColor: [brandBlue, blueHalf, quietInk],
                        borderColor: apColor('--ap-surface', isDarkMode ? '#252526' : '#FFFFFF'),
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    cutout: '60%',
                    plugins: {
                        legend: {
                            display: false
                        }
                    }
                }
            });

            // Signup Method Trend Chart (Stacked Bar)
            const signupMethodTrendCtx = document.getElementById('signupMethodTrendChart').getContext('2d');
            // Each method's sign-ups per period, all of them and organizers; the other accounts
            // are the difference. The chart opens on organizers, as the buttons do.
            const signupSeries = {
                all: [AdminUsersConfig.trend.emailUsers, AdminUsersConfig.trend.googleUsers, AdminUsersConfig.trend.hybridUsers],
                organizers: [AdminUsersConfig.trend.emailOrganizers, AdminUsersConfig.trend.googleOrganizers, AdminUsersConfig.trend.hybridOrganizers],
            };
            signupSeries.others = signupSeries.all.map((series, i) => series.map((n, j) => n - signupSeries.organizers[i][j]));
            const signupMethodTrendChart = new Chart(signupMethodTrendCtx, {
                type: 'bar',
                data: {
                    labels: AdminUsersConfig.trend.labels,
                    datasets: [
                        {
                            label: AdminUsersConfig.labels.email,
                            data: signupSeries.organizers[0],
                            backgroundColor: brandBlue,
                            stack: 'signups'
                        },
                        {
                            label: AdminUsersConfig.labels.google,
                            data: signupSeries.organizers[1],
                            backgroundColor: blueHalf,
                            stack: 'signups'
                        },
                        {
                            label: AdminUsersConfig.labels.hybrid,
                            data: signupSeries.organizers[2],
                            backgroundColor: quietInk,
                            stack: 'signups'
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                color: textColor,
                                boxWidth: 12,
                                padding: 8
                            }
                        }
                    },
                    scales: {
                        x: {
                            stacked: true,
                            grid: {
                                color: gridColor
                            },
                            ticks: {
                                color: textColor
                            }
                        },
                        y: {
                            stacked: true,
                            beginAtZero: true,
                            grid: {
                                color: gridColor
                            },
                            ticks: {
                                color: textColor,
                                precision: 0
                            }
                        }
                    }
                }
            });

            // Organizers, other accounts or all: the chart and the three figures under it.
            const segmentOn = 'bg-white dark:bg-gray-900 text-gray-900 dark:text-white shadow-[inset_0_2px_4px_rgba(0,0,0,0.08)]'.split(' ');
            const segmentOff = 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-300'.split(' ');
            const numberFormat = new Intl.NumberFormat(document.documentElement.lang || undefined);
            document.querySelectorAll('#signup-segments [data-segment]').forEach((button) => {
                button.addEventListener('click', () => {
                    const segment = button.dataset.segment;
                    document.querySelectorAll('#signup-segments [data-segment]').forEach((other) => {
                        const on = other === button;
                        other.setAttribute('aria-pressed', on ? 'true' : 'false');
                        other.classList.remove(...(on ? segmentOff : segmentOn));
                        other.classList.add(...(on ? segmentOn : segmentOff));
                    });
                    signupMethodTrendChart.data.datasets.forEach((dataset, i) => { dataset.data = signupSeries[segment][i]; });
                    signupMethodTrendChart.update();
                    document.querySelectorAll('.page-stat-value[data-organizers]').forEach((figure) => {
                        const all = Number(figure.dataset.all), organizers = Number(figure.dataset.organizers);
                        figure.textContent = numberFormat.format(segment === 'all' ? all : segment === 'organizers' ? organizers : all - organizers);
                    });
                });
            });

            // UTM Sources Bar Chart (selected period)
            if (AdminUsersConfig.utmSourcesInPeriod) {
                const utmSourcesCtx = document.getElementById('utmSourcesChart').getContext('2d');
                new Chart(utmSourcesCtx, {
                    type: 'bar',
                    data: {
                        labels: AdminUsersConfig.utmSourcesInPeriod.labels,
                        datasets: [{
                            label: AdminUsersConfig.labels.users,
                            data: AdminUsersConfig.utmSourcesInPeriod.data,
                            backgroundColor: brandBlue
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false }
                        },
                        scales: {
                            x: {
                                beginAtZero: true,
                                grid: { color: gridColor },
                                ticks: { color: textColor, precision: 0 }
                            },
                            y: {
                                grid: { display: false },
                                ticks: { color: textColor }
                            }
                        }
                    }
                });
            }

            // UTM Top Sources Bar Chart (all time)
            if (AdminUsersConfig.topUtmSources) {
                const utmTopSourcesCtx = document.getElementById('utmTopSourcesChart').getContext('2d');
                new Chart(utmTopSourcesCtx, {
                    type: 'bar',
                    data: {
                        labels: AdminUsersConfig.topUtmSources.labels,
                        datasets: [{
                            label: AdminUsersConfig.labels.users,
                            data: AdminUsersConfig.topUtmSources.data,
                            backgroundColor: brandBlue
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false }
                        },
                        scales: {
                            x: {
                                beginAtZero: true,
                                grid: { color: gridColor },
                                ticks: { color: textColor, precision: 0 }
                            },
                            y: {
                                grid: { display: false },
                                ticks: { color: textColor }
                            }
                        }
                    }
                });
            }

            // Top Referrer Domains Bar Chart (all time)
            if (AdminUsersConfig.topReferrerDomains) {
                const topReferrersCtx = document.getElementById('topReferrersChart').getContext('2d');
                new Chart(topReferrersCtx, {
                    type: 'bar',
                    data: {
                        labels: AdminUsersConfig.topReferrerDomains.labels,
                        datasets: [{
                            label: AdminUsersConfig.labels.users,
                            data: AdminUsersConfig.topReferrerDomains.data,
                            backgroundColor: brandBlue
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false }
                        },
                        scales: {
                            x: {
                                beginAtZero: true,
                                grid: { color: gridColor },
                                ticks: { color: textColor, precision: 0 }
                            },
                            y: {
                                grid: { display: false },
                                ticks: { color: textColor }
                            }
                        }
                    }
                });
            }

            // Onboarding funnel: conversion rates over time
            const onboardingCanvas = document.getElementById('onboardingFunnelChart');
            if (onboardingCanvas) {
                const funnelIsRtl = AdminUsersConfig.funnel.isRtl;
                const funnelLastIndex = AdminUsersConfig.funnel.lastIndex;
                const dashLast = (ctx) => ctx.p1DataIndex === funnelLastIndex ? [6, 6] : undefined;
                const funnelDatasets = [];
                if (AdminUsersConfig.funnel.hasTraffic) {
                    funnelDatasets.push({
                        label: AdminUsersConfig.labels.visitorToSignup,
                        data: AdminUsersConfig.funnel.visitorToSignup,
                        borderColor: brandBlue,
                        backgroundColor: brandBlue,
                        spanGaps: true,
                        tension: 0.3,
                        segment: { borderDash: dashLast },
                    });
                }
                funnelDatasets.push({
                    label: AdminUsersConfig.labels.signupToSchedule,
                    data: AdminUsersConfig.funnel.signupToSchedule,
                    borderColor: blueHalf,
                    backgroundColor: blueHalf,
                    spanGaps: true,
                    tension: 0.3,
                    segment: { borderDash: dashLast },
                });
                funnelDatasets.push({
                    label: AdminUsersConfig.labels.signupToEvent,
                    data: AdminUsersConfig.funnel.signupToEvent,
                    borderColor: quietInk,
                    backgroundColor: quietInk,
                    spanGaps: true,
                    tension: 0.3,
                    segment: { borderDash: dashLast },
                });

                new Chart(onboardingCanvas.getContext('2d'), {
                    type: 'line',
                    data: {
                        labels: AdminUsersConfig.funnel.labels,
                        datasets: funnelDatasets,
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: {
                                position: 'bottom',
                                labels: { color: textColor, boxWidth: 12, padding: 8 }
                            },
                            tooltip: {
                                callbacks: {
                                    label: (c) => c.dataset.label + ': ' + (c.parsed.y === null ? 'n/a' : c.parsed.y + '%')
                                }
                            }
                        },
                        scales: {
                            x: {
                                reverse: funnelIsRtl,
                                grid: { color: gridColor },
                                ticks: { color: textColor }
                            },
                            y: {
                                beginAtZero: true,
                                suggestedMax: 100,
                                grid: { color: gridColor },
                                ticks: { color: textColor, callback: (v) => v + '%' }
                            }
                        }
                    }
                });
            }
        }

        // Initialize charts when DOM is ready
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initCharts);
        } else {
            initCharts();
        }
