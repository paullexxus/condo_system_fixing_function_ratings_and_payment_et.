// Reservation Management JavaScript
const reservationManager = {
    config: {
        userRole: 'admin',
        baseUrl: window.location.origin + '/BookIT/modules'
    },

    init: function(config) {
        // Merge configuration
        Object.assign(this.config, config);
        
        // Initialize DataTables
        this.initializeDataTables();
        
        // Initialize event listeners
        this.initializeEventListeners();
        
        // Initialize charts if admin
        if (this.config.userRole === 'admin' && this.config.monthlyData && this.config.monthlyData.length > 0) {
            this.initializeReservationChart(this.config.monthlyData);
        }
        
        console.log('Reservation Manager initialized for:', this.config.userRole);
    },

    initializeDataTables: function() {
        if ($.fn.DataTable.isDataTable('#reservationsTable')) {
            $('#reservationsTable').DataTable().destroy();
        }

        const columnCount = $('#reservationsTable thead th').length;
        this.dataTable = $('#reservationsTable').DataTable({
            pageLength: 10,
            order: [[columnCount - 2, 'desc']], // Sort by Created Date (second to last)
            columnDefs: [
                { orderable: false, targets: -1 } // Actions column (last) not sortable
            ],
            language: {
                search: "_INPUT_",
                searchPlaceholder: "Search records...",
                emptyTable: "No reservations found in the system",
                zeroRecords: "No matching reservations found"
            },
            drawCallback: function() {
                $('.dataTables_paginate > .pagination').addClass('pagination-sm');
            }
        });
    },

    initializeEventListeners: function() {
        const _this = this;

        // Handle Export Button Click
        const confirmExportBtn = document.getElementById('confirmExport');
        if (confirmExportBtn) {
            confirmExportBtn.addEventListener('click', function(e) {
                e.preventDefault();
                _this.handleExport();
            });
        }

        // Handle Notification Button Click
        const sendNotifBtn = document.getElementById('sendNotifBtn');
        if (sendNotifBtn) {
            sendNotifBtn.addEventListener('click', function(e) {
                e.preventDefault();
                _this.sendNotification();
            });
        }

        // Delegate events for dynamic buttons
        document.addEventListener('click', (e) => {
            // Approve button
            if (e.target.closest('.approve-btn')) {
                const reservationId = e.target.closest('.approve-btn').dataset.id;
                this.approveReservation(reservationId);
            }
            
            // Reject button
            if (e.target.closest('.reject-btn')) {
                const reservationId = e.target.closest('.reject-btn').dataset.id;
                this.showRejectModal(reservationId);
            }
            
            // Notes button
            if (e.target.closest('.notes-btn')) {
                const reservationId = e.target.closest('.notes-btn').dataset.id;
                this.showNotesModal(reservationId);
            }
            
            // Special requests button
            if (e.target.closest('.view-requests')) {
                const requests = e.target.closest('.view-requests').dataset.requests;
                this.showSpecialRequests(requests);
            }
            
            // Status update buttons
            if (e.target.closest('.update-status')) {
                const button = e.target.closest('.update-status');
                const reservationId = button.dataset.id;
                const newStatus = button.dataset.status;
                this.updateReservationStatus(reservationId, newStatus);
            }
        });
    },

    showNotificationModal: function() {
        const modal = new bootstrap.Modal(document.getElementById('notificationModal'));
        modal.show();
    },

    sendNotification: function() {
        const target = document.getElementById('notifTarget').value;
        const subject = document.getElementById('notifSubject').value;
        const message = document.getElementById('notifMessage').value;

        if (!subject || !message) {
            alert('Please fill in both subject and message.');
            return;
        }

        const sendBtn = document.getElementById('sendNotifBtn');
        const originalText = sendBtn.innerHTML;
        sendBtn.disabled = true;
        sendBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Sending...';

        fetch(this.config.baseUrl + '/../api/admin/send_bulk_notification.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: `target=${encodeURIComponent(target)}&subject=${encodeURIComponent(subject)}&message=${encodeURIComponent(message)}`
        })
        .then(response => response.json())
        .then(data => {
            sendBtn.disabled = false;
            sendBtn.innerHTML = originalText;
            
            if (data.success) {
                this.showNotification(`Successfully sent notifications to ${data.count} users.`, 'success');
                const modal = bootstrap.Modal.getInstance(document.getElementById('notificationModal'));
                if (modal) {
                    modal.hide();
                    document.getElementById('notificationForm').reset();
                }
            } else {
                this.showNotification(`Error: ${data.message}`, 'danger');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            sendBtn.disabled = false;
            sendBtn.innerHTML = originalText;
            this.showNotification('A network error occurred while sending notifications.', 'danger');
        });
    },


    // EXPORT LOGIC
    handleExport: function() {
        const type = document.getElementById('exportType').value;
        const limitStr = document.getElementById('exportLimit').value;
        const snapshot = document.getElementById('exportSnapshot');
        
        if (!snapshot || !this.dataTable) return;

        // Step 1: Prep Snapshot Container
        snapshot.innerHTML = '';
        snapshot.style.display = 'block';
        
        // Header for Export
        const exportHeader = `
            <div style="text-align: center; border-bottom: 3px solid #000; margin-bottom: 30px; padding-bottom: 20px; font-family: Arial, sans-serif;">
                <h1 style="margin: 0; font-size: 28pt; font-weight: 900; color: #000;">BOOKIT RESERVATION REPORT</h1>
                <p style="margin: 8px 0; font-size: 14pt; font-weight: 700;">Generated: ${new Date().toLocaleString()}</p>
                <p style="margin: 4px 0; font-size: 12pt;">Role: ${this.config.userRole.toUpperCase()} View</p>
            </div>
        `;
        snapshot.innerHTML = exportHeader;

        // Step 2: Get Data from DataTables
        const rawData = this.dataTable.rows({ search: 'applied' }).data().toArray();
        const limit = limitStr === 'all' ? rawData.length : parseInt(limitStr);
        const exportData = rawData.slice(0, limit);

        // Step 3: Build Table for Export
        const table = document.createElement('table');
        table.style.width = '100%';
        table.style.borderCollapse = 'collapse';
        table.style.fontSize = '11pt';
        table.style.fontFamily = 'Arial, sans-serif';

        // Add Header
        const thead = document.createElement('thead');
        const headerRow = document.createElement('tr');
        const headers = ['ID', 'Renter', 'Unit', 'Branch', 'Host', 'Check-in', 'Check-out', 'Amount', 'Payment', 'Status', 'Date'];
        
        headers.forEach(h => {
            const th = document.createElement('th');
            th.innerText = h.toUpperCase();
            th.style.border = '2px solid #000';
            th.style.padding = '12px 8px';
            th.style.backgroundColor = '#e9ecef';
            th.style.textAlign = 'left';
            th.style.fontWeight = '900';
            headerRow.appendChild(th);
        });
        thead.appendChild(headerRow);
        table.appendChild(thead);

        // Add Body
        const tbody = document.createElement('tbody');
        exportData.forEach(row => {
            const tr = document.createElement('tr');
            row.forEach((cell, idx) => {
                if (idx === 11) return; // Skip Actions column
                const td = document.createElement('td');
                td.style.border = '1px solid #333';
                td.style.padding = '10px 8px';
                td.style.fontWeight = '700'; // Make text bolder for readability
                td.style.color = '#000';
                
                let cleanText = cell.replace(/<[^>]*>?/gm, '').trim();
                if (idx === 0) cleanText = cleanText.split('\n')[0].trim();
                
                td.innerText = cleanText;
                tr.appendChild(td);
            });
            tbody.appendChild(tr);
        });
        table.appendChild(tbody);
        snapshot.appendChild(table);

        // Step 4: Execute Export
        const modalEl = document.getElementById('exportOptionsModal');
        const modal = bootstrap.Modal.getInstance(modalEl);
        if (modal) modal.hide();

        document.body.classList.add('exporting-active');

        if (type === 'print') {
            setTimeout(() => {
                window.print();
                document.body.classList.remove('exporting-active');
                snapshot.style.display = 'none';
            }, 500);
        } else {
            const filename = `Reservation_Report_${new Date().toISOString().slice(0, 10)}.pdf`;
            const options = {
                margin: [0.3, 0.3, 0.3, 0.3],
                filename: filename,
                image: { type: 'jpeg', quality: 1.0 },
                html2canvas: { scale: 3, useCORS: true, logging: false },
                jsPDF: { unit: 'in', format: 'letter', orientation: 'landscape' },
                pagebreak: { mode: ['avoid-all', 'css', 'legacy'] }
            };

            html2pdf().set(options).from(snapshot).save().then(() => {
                document.body.classList.remove('exporting-active');
                snapshot.style.display = 'none';
            }).catch(err => {
                console.error("PDF Export Error:", err);
                document.body.classList.remove('exporting-active');
                snapshot.style.display = 'none';
            });
        }
    },

    exportToExcel: function() {
        if (!this.dataTable) return;
        
        this.showNotification('Preparing Excel download...', 'info');
        
        // 1. Get filtered data
        const rawData = this.dataTable.rows({ search: 'applied' }).data().toArray();
        
        // 2. Format for Excel
        const headers = ['ID', 'Renter', 'Unit', 'Branch', 'Host', 'Check-in', 'Check-out', 'Amount', 'Payment', 'Status', 'Date'];
        const excelData = [headers];
        
        rawData.forEach(row => {
            const cleanRow = row.slice(0, 11).map((cell, idx) => {
                let text = cell.replace(/<[^>]*>?/gm, '').trim();
                if (idx === 0) text = text.split('\n')[0].trim();
                return text;
            });
            excelData.push(cleanRow);
        });

        // 3. Create Workbook
        const wb = XLSX.utils.book_new();
        const ws = XLSX.utils.aoa_to_sheet(excelData);
        
        // Set column widths
        const wscols = [
            {wch: 15}, {wch: 25}, {wch: 15}, {wch: 15}, {wch: 15}, 
            {wch: 12}, {wch: 12}, {wch: 12}, {wch: 15}, {wch: 15}, {wch: 15}
        ];
        ws['!cols'] = wscols;

        XLSX.utils.book_append_sheet(wb, ws, "Reservations");

        // 4. Download
        const filename = `Reservations_${new Date().toISOString().slice(0, 10)}.xlsx`;
        XLSX.writeFile(wb, filename);
        
        this.showNotification('Excel file downloaded successfully!', 'success');
    },


    // REFRESH
    refreshReservations: function() {
        if (this.dataTable) {
            window.location.reload();
        } else {
            window.location.reload();
        }
    },

    // OTHER UI HELPERS
    showNotification: function(message, type = 'info') {
        const icon = type === 'success' ? 'check-circle' : 'exclamation-circle';
        const alertClass = type === 'success' ? 'alert-success' : 'alert-danger';
        
        const alertDiv = document.createElement('div');
        alertDiv.className = `alert ${alertClass} alert-dismissible fade show border-0 shadow-sm mx-3 mt-3`;
        alertDiv.style.position = 'fixed';
        alertDiv.style.top = '20px';
        alertDiv.style.right = '20px';
        alertDiv.style.zIndex = '9999';
        alertDiv.style.minWidth = '300px';
        
        alertDiv.innerHTML = `
            <i class="fas fa-${icon} me-2"></i>
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        `;

        document.body.appendChild(alertDiv);
        setTimeout(() => { if (alertDiv.parentElement) alertDiv.remove(); }, 5000);
    },

    initializeReservationChart: function(monthlyData) {
        const ctx = document.getElementById('reservationChart');
        if (!ctx) return;

        // Clean up existing chart if it exists
        if (this.resChart) {
            this.resChart.destroy();
        }

        // Format labels: 2026-03 -> Mar 2026
        const monthNames = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
        const labels = monthlyData.map(item => {
            const [year, month] = item.month.split('-');
            return `${monthNames[parseInt(month) - 1]} ${year}`;
        }).reverse();
        
        const counts = monthlyData.map(item => item.count).reverse();

        // If no data, show a flat line or placeholder
        if (labels.length === 0) {
            labels.push('No Data');
            counts.push(0);
        }

        this.resChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Reservations',
                    data: counts,
                    borderColor: '#0d6efd',
                    backgroundColor: 'rgba(13, 110, 253, 0.1)',
                    tension: 0.4,
                    fill: true,
                    pointBackgroundColor: '#0d6efd',
                    pointRadius: 4,
                    pointHoverRadius: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { 
                    legend: { display: false },
                    tooltip: {
                        mode: 'index',
                        intersect: false,
                        padding: 10
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { stepSize: 1, precision: 0 },
                        grid: { display: true, color: 'rgba(0,0,0,0.05)' }
                    },
                    x: {
                        grid: { display: false }
                    }
                },
                interaction: {
                    intersect: false,
                    mode: 'nearest'
                }
            }
        });
    }

};

window.reservationManager = reservationManager;