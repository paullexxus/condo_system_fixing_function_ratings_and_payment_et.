/**
 * Admin Reports Logic
 * Handles Pagination (DataTables) and Configurable Export (Print/PDF)
 */

jQuery(document).ready(function($) {
    console.log("Reports JS Loaded");

    // 1. Initialize DataTables for all 4 tables
    const tableIds = ['usersTable', 'branchesTable', 'unitsTable', 'reservationsTable'];
    const tables = {};

    tableIds.forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            tables[id] = $(el).DataTable({
                pageLength: 10,
                language: {
                    search: "_INPUT_",
                    searchPlaceholder: "Search table..."
                }
            });
        }
    });

    // Sync global search with DataTables
    const globalSearch = document.getElementById('globalSearch');
    if (globalSearch) {
        globalSearch.addEventListener('input', function(e) {
            const searchTerm = e.target.value;
            tableIds.forEach(id => {
                if (tables[id]) tables[id].search(searchTerm).draw();
            });
        });
    }

    // 2. Export Modal Logic
    const exportLimitInput = document.getElementById('exportLimit');
    const exportAllCheck = document.getElementById('exportAll');
    const confirmBtn = document.getElementById('confirmExport');

    if (exportAllCheck && exportLimitInput) {
        exportAllCheck.addEventListener('change', function() {
            exportLimitInput.disabled = this.checked;
            if (this.checked) exportLimitInput.classList.add('bg-light');
            else exportLimitInput.classList.remove('bg-light');
        });
    }

    if (confirmBtn) {
        confirmBtn.addEventListener('click', function(e) {
            e.preventDefault();
            console.log("Confirm Export Clicked");

            try {
                const limitInput = document.getElementById('exportLimit');
                const allCheck = document.getElementById('exportAll');
                const cleanCheck = document.getElementById('cleanDataOnly');
                const typeInput = document.querySelector('input[name="exportType"]:checked');

                if (!typeInput) {
                    alert("Please select an export type.");
                    return;
                }

                const limit = (allCheck && allCheck.checked) ? 'all' : parseInt(limitInput.value) || 10;
                const cleanMode = cleanCheck ? cleanCheck.checked : false;
                const exportType = typeInput.value;
                
                console.log("Exporting:", { limit, cleanMode, exportType });

                // Close modal using Bootstrap 5 API
                const modalEl = document.getElementById('exportModal');
                if (modalEl) {
                    const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
                    modal.hide();
                }

                // Execute export logic
                handleExport(limit, cleanMode, exportType);
            } catch (err) {
                console.error("Export Error:", err);
                alert("An error occurred while preparing the export. Please check the console.");
            }
        });
    }

    /**
     * CORE EXPORT LOGIC
     * Uses dataset snapshots to ensure isolation from UI state
     */
    function handleExport(limit, cleanMode, exportType) {
        const snapshot = document.getElementById('exportSnapshot');
        if (!snapshot) {
            console.error("Export snapshot container not found!");
            return;
        }
        
        snapshot.innerHTML = ''; // Clear

        // Step 1: Add Header if NOT clean mode
        if (!cleanMode) {
            const headerEl = document.querySelector('.report-header');
            if (headerEl) {
                const originalHeader = headerEl.cloneNode(true);
                const actions = originalHeader.querySelector('.report-actions');
                if (actions) actions.remove();
                snapshot.appendChild(originalHeader);
            }
        }

        // Step 2: Build tables from snapshots
        tableIds.forEach(id => {
            const tableApi = tables[id];
            if (!tableApi) return;

            const tableEl = document.getElementById(id);
            if (!tableEl) return;

            const sectionModule = tableEl.closest('.section-module');
            const titleEl = sectionModule ? sectionModule.querySelector('h2') : null;
            const title = titleEl ? titleEl.innerText : "Report Table";
            
            // Get filtered & sorted data
            const rawData = tableApi.rows({ search: 'applied', order: 'applied' }).data().toArray();
            
            // Apply limit
            const exportData = limit === 'all' ? rawData : rawData.slice(0, limit);
            
            if (exportData.length > 0) {
                const moduleDiv = document.createElement('div');
                moduleDiv.className = 'section-module';
                
                const h2 = document.createElement('h2');
                h2.style.marginBottom = '10px';
                h2.style.fontSize = '1.3em';
                h2.style.fontWeight = 'bold';
                h2.style.borderBottom = '1px solid #000';
                h2.style.paddingBottom = '5px';
                h2.innerText = title; // No icons, no extra labels
                moduleDiv.appendChild(h2);

                const tableContainer = document.createElement('div');
                tableContainer.className = 'table-responsive';
                
                const table = document.createElement('table');
                table.className = 'table table-bordered'; // Simple border
                table.style.width = '100%';
                table.style.borderCollapse = 'collapse';
                
                // Clone Header
                const originalThead = tableEl.querySelector('thead');
                if (originalThead) {
                    const thead = originalThead.cloneNode(true);
                    // Remove any styling from header cells
                    thead.querySelectorAll('th').forEach(th => {
                        th.style.backgroundColor = '#f2f2f2';
                        th.style.color = '#000';
                        th.style.padding = '8px';
                        th.style.textAlign = 'left';
                        th.style.border = '1px solid #000';
                    });
                    table.appendChild(thead);
                }
                
                // Build Body from Data
                const tbody = document.createElement('tbody');
                exportData.forEach(rowData => {
                    const tr = document.createElement('tr');
                    rowData.forEach(cellData => {
                        const td = document.createElement('td');
                        td.style.padding = '8px';
                        td.style.border = '1px solid #000';
                        
                        // Strip badges and icons from cell data for pure text
                        let cleanCell = cellData.replace(/<i class=".*?"><\/i>/g, ''); // Remove icons
                        cleanCell = cleanCell.replace(/<span class="badge.*?">(.*?)<\/span>/g, '$1'); // Keep only badge text
                        
                        td.innerHTML = cleanCell;
                        tr.appendChild(td);
                    });
                    tbody.appendChild(tr);
                });
                table.appendChild(tbody);
                
                tableContainer.appendChild(table);
                moduleDiv.appendChild(tableContainer);
                snapshot.appendChild(moduleDiv);
            }
        });

        if (snapshot.children.length === 0) {
            alert("No data found to export with current filters.");
            return;
        }

        // Step 3: Add Minimal Footer
        const footer = document.createElement('div');
        footer.style.marginTop = '20px';
        footer.style.fontSize = '0.8em';
        footer.style.textAlign = 'right';
        footer.innerHTML = `Report generated on ${new Date().toLocaleString()}`;
        snapshot.appendChild(footer);

        // Step 4: Execute Export
        document.body.classList.add('exporting-active');

        if (exportType === 'print') {
            setTimeout(() => {
                window.print();
                // Cleanup after print
                setTimeout(() => {
                    document.body.classList.remove('exporting-active');
                    snapshot.innerHTML = '';
                }, 1000);
            }, 500);
        } else {
            // PDF Generation using html2pdf
            if (typeof html2pdf === 'undefined') {
                alert("PDF library (html2pdf) not loaded. Please try Print mode.");
                document.body.classList.remove('exporting-active');
                return;
            }

            const filename = `Admin_Report_${new Date().toISOString().slice(0, 10)}.pdf`;
            
            // Optimization for page breaks
            const options = {
                margin: [0.5, 0.5, 0.5, 0.5],
                filename: filename,
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: { 
                    scale: 2, 
                    useCORS: true,
                    logging: false,
                    letterRendering: true
                },
                jsPDF: { unit: 'in', format: 'letter', orientation: 'portrait' },
                pagebreak: { mode: ['avoid-all', 'css', 'legacy'] }
            };

            html2pdf().set(options).from(snapshot).save().then(() => {
                document.body.classList.remove('exporting-active');
                snapshot.innerHTML = '';
            }).catch(err => {
                console.error("PDF Generation Error:", err);
                document.body.classList.remove('exporting-active');
            });
        }
    }
});