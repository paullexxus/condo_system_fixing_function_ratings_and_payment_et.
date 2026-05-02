// Amenity Management JavaScript
class AmenityManager {
    constructor() {
        this.init();
    }

    init() {
        this.initializeEventListeners();
        this.initializeTooltips();
        this.initializeFilters();
    }

    initializeEventListeners() {
        // Search functionality
        const searchInput = document.getElementById('searchInput');
        if (searchInput) {
            searchInput.addEventListener('input', (e) => {
                this.filterAmenities();
            });
        }

        // Filter functionality
        const branchFilter = document.getElementById('branchFilter');
        const statusFilter = document.getElementById('statusFilter');
        const sortSelect = document.getElementById('sortSelect');

        if (branchFilter) {
            branchFilter.addEventListener('change', () => {
                this.filterAmenities();
            });
        }

        if (statusFilter) {
            statusFilter.addEventListener('change', () => {
                this.filterAmenities();
            });
        }

        if (sortSelect) {
            sortSelect.addEventListener('change', () => {
                this.sortAmenities();
            });
        }

        // Reset filters
        const resetFilters = document.getElementById('resetFilters');
        const resetEmptyState = document.getElementById('resetEmptyState');

        if (resetFilters) {
            resetFilters.addEventListener('click', () => {
                this.resetFilters();
            });
        }

        if (resetEmptyState) {
            resetEmptyState.addEventListener('click', () => {
                this.resetFilters();
            });
        }

        // Edit amenity buttons
        document.querySelectorAll('.edit-amenity').forEach(button => {
            button.addEventListener('click', (e) => {
                this.handleEditAmenity(e);
            });
        });

        // Toggle availability buttons
        document.querySelectorAll('.toggle-availability').forEach(button => {
            button.addEventListener('click', (e) => {
                this.handleToggleAvailability(e);
            });
        });

        // Delete amenity buttons
        document.querySelectorAll('.delete-amenity').forEach(button => {
            button.addEventListener('click', (e) => {
                this.handleDeleteAmenity(e);
            });
        });

        // View bookings buttons
        document.querySelectorAll('.view-bookings').forEach(button => {
            button.addEventListener('click', (e) => {
                this.handleViewBookings(e);
            });
        });

        // Form submission
        const addAmenityForm = document.getElementById('addAmenityForm');
        if (addAmenityForm) {
            addAmenityForm.addEventListener('submit', (e) => {
                this.handleAddAmenity(e);
            });
        }
    }

    initializeTooltips() {
        const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        this.tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });
    }

    initializeFilters() {
        // Initialize filter values from URL parameters if needed
        const urlParams = new URLSearchParams(window.location.search);
        const branchFilter = urlParams.get('branch');
        const statusFilter = urlParams.get('status');
        
        const branchSelect = document.getElementById('branchFilter');
        const statusSelect = document.getElementById('statusFilter');
        
        if (branchFilter && branchSelect) {
            branchSelect.value = branchFilter;
        }
        if (statusFilter && statusSelect) {
            statusSelect.value = statusFilter;
        }
        
        this.filterAmenities();
    }

    filterAmenities() {
        const searchInput = document.getElementById('searchInput');
        const branchFilter = document.getElementById('branchFilter');
        const statusFilter = document.getElementById('statusFilter');
        
        if (!searchInput || !branchFilter || !statusFilter) return;
        
        const searchTerm = searchInput.value.toLowerCase();
        const branchValue = branchFilter.value;
        const statusValue = statusFilter.value;
        
        let totalVisibleRows = 0;
        const hasFilters = searchTerm !== '' || branchValue !== '' || statusValue !== '';
        
        document.querySelectorAll('.amenities-section').forEach(section => {
            let visibleInSection = 0;
            const dataRows = section.querySelectorAll('.amenity-row');
            
            dataRows.forEach(row => {
                const amenityName = row.getAttribute('data-name') || '';
                const branchId = row.getAttribute('data-branch-id') || '';
                const status = row.getAttribute('data-status') || '';
                
                const matchesSearch = amenityName.includes(searchTerm);
                const matchesBranch = !branchValue || branchId === branchValue;
                const matchesStatus = !statusValue || status === statusValue;
                
                if (matchesSearch && matchesBranch && matchesStatus) {
                    row.style.display = '';
                    visibleInSection++;
                    totalVisibleRows++;
                } else {
                    row.style.display = 'none';
                }
            });
            
            if (dataRows.length > 0) {
                // Toggle section visibility based on visible matches
                section.style.display = (visibleInSection === 0) ? 'none' : '';
            } else {
                // If there are no data rows originally (empty section naturally),
                // hide the section if filters are active so we can show empty state if all are hidden
                section.style.display = hasFilters ? 'none' : '';
            }
        });
        
        this.toggleEmptyState(totalVisibleRows === 0 && hasFilters);
    }

    sortAmenities() {
        const sortSelect = document.getElementById('sortSelect');
        if (!sortSelect) return;
        
        const sortBy = sortSelect.value;
        const tables = document.querySelectorAll('.amenities-table');
        if (tables.length === 0) return;
        
        tables.forEach(table => {
            const tbody = table.querySelector('tbody');
            if(!tbody) return;
            
            const rows = Array.from(tbody.querySelectorAll('.amenity-row'));
            if(rows.length === 0) return;
            
            rows.sort((a, b) => {
                switch (sortBy) {
                    case 'name':
                        return (a.getAttribute('data-name') || '').localeCompare(b.getAttribute('data-name') || '');
                    case 'date':
                        return parseInt(b.getAttribute('data-date') || 0) - parseInt(a.getAttribute('data-date') || 0);
                    case 'branch':
                        const ab = a.querySelector('.branch-badge');
                        const bb = b.querySelector('.branch-badge');
                        return (ab ? ab.textContent : '').localeCompare(bb ? bb.textContent : '');
                    case 'fee':
                        return parseFloat(b.getAttribute('data-fee') || 0) - parseFloat(a.getAttribute('data-fee') || 0);
                    default:
                        return 0;
                }
            });
            
            // Remove and re-append sorted rows
            rows.forEach(row => row.remove());
            rows.forEach(row => tbody.appendChild(row));
        });
        
        this.filterAmenities(); // Re-apply filters after sorting
    }

    resetFilters() {
        const searchInput = document.getElementById('searchInput');
        const branchFilter = document.getElementById('branchFilter');
        const statusFilter = document.getElementById('statusFilter');
        const sortSelect = document.getElementById('sortSelect');
        
        if (searchInput) searchInput.value = '';
        if (branchFilter) branchFilter.value = '';
        if (statusFilter) statusFilter.value = '';
        if (sortSelect) sortSelect.value = 'name';
        
        this.filterAmenities();
        this.sortAmenities();
    }

    toggleEmptyState(show) {
        const emptyState = document.getElementById('emptyState');
        const sections = document.querySelectorAll('.amenities-section');
        
        if (!emptyState) return;
        
        if (show) {
            sections.forEach(t => t.style.display = 'none');
            emptyState.style.display = 'block';
        } else {
            // Note: section visibility is managed precisely by filterAmenities() when there are matches
            emptyState.style.display = 'none';
        }
    }

    async handleEditAmenity(event) {
        const amenityId = event.currentTarget.getAttribute('data-amenity-id');
        
        try {
            const response = await fetch(`../actions/get_amenity.php?id=${amenityId}`);
            const data = await response.json();
            
            if (data.success) {
                this.populateEditModal(data.amenity);
            } else {
                this.showAlert('Error loading amenity data', 'danger');
            }
        } catch (error) {
            console.error('Error:', error);
            this.showAlert('Error loading amenity data', 'danger');
        }
    }

    populateEditModal(amenity) {
        const modal = document.getElementById('addAmenityModal');
        if (!modal) return;
        
        const type = parseFloat(amenity.hourly_rate) > 0 ? 'paid' : 'free';
        
        const title = modal.querySelector('.modal-title');
        const submitBtn = document.getElementById('submitAmenityBtn');
        const form = document.getElementById('amenityForm');
        
        // Update UI for Edit mode
        title.innerHTML = type === 'free' ? 'Edit Free Amenity' : 'Edit Paid Amenity';
        submitBtn.innerHTML = '<i class="fas fa-save"></i> Save Changes';
        
        const rateContainer = document.getElementById('amenityRateContainer');
        const rateInput = document.getElementById('amenityRate');
        const typeInput = document.getElementById('amenityFormType');
        
        if (type === 'free') {
            if(rateContainer) rateContainer.style.display = 'none';
            if(rateInput) rateInput.removeAttribute('required');
        } else {
            if(rateContainer) rateContainer.style.display = 'block';
            if(rateInput) rateInput.setAttribute('required', 'required');
        }
        if(typeInput) typeInput.value = type;
        
        // Populate fields
        document.getElementById('amenityName').value = amenity.amenity_name || '';
        document.getElementById('amenityDescription').value = amenity.description || '';
        document.getElementById('amenityRate').value = amenity.hourly_rate || '';
        
        const feeTypeSelect = document.getElementById('amenityFeeType');
        if (feeTypeSelect && amenity.fee_type) {
            feeTypeSelect.value = amenity.fee_type;
        }
        
        const branchSelect = document.getElementById('amenityBranch');
        if (branchSelect && amenity.branch_id) {
            branchSelect.value = amenity.branch_id;
        }
        
        const availableCheck = document.getElementById('amenityAvailable');
        if (availableCheck) {
            availableCheck.checked = parseInt(amenity.is_available) === 1;
        }
        
        // Store amenity ID in a hidden field
        let idField = document.getElementById('editAmenityId');
        if (!idField) {
            idField = document.createElement('input');
            idField.type = 'hidden';
            idField.id = 'editAmenityId';
            idField.name = 'amenity_id';
            form.appendChild(idField);
        }
        idField.value = amenity.amenity_id;
        
        // Show modal
        modal.style.display = 'flex';
        document.body.style.overflow = 'hidden';
    }

    async handleToggleAvailability(event) {
        const button = event.currentTarget;
        const amenityId = button.getAttribute('data-amenity-id');
        const action = button.getAttribute('data-action');
        
        // The first td contains the strong tag with the amenity name
        const nameElement = button.closest('.amenity-row').querySelector('td strong');
        const amenityName = nameElement ? nameElement.textContent : 'this amenity';
        
        const confirmMessage = action === 'enable' 
            ? `Are you sure you want to enable "${amenityName}"?`
            : `Are you sure you want to disable "${amenityName}"?`;
        
        if (!confirm(confirmMessage)) {
            return;
        }
        
        try {
            const response = await fetch('../actions/toggle_amenity.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `amenity_id=${amenityId}&action=${action}`
            });
            
            const data = await response.json();
            
            if (data.success) {
                this.showAlert(data.message, 'success');
                setTimeout(() => {
                    location.reload();
                }, 1000);
            } else {
                this.showAlert(data.message, 'danger');
            }
        } catch (error) {
            console.error('Error:', error);
            this.showAlert('Error updating amenity availability', 'danger');
        }
    }

    async handleDeleteAmenity(event) {
        const button = event.currentTarget;
        const amenityId = button.getAttribute('data-amenity-id');
        const amenityName = button.getAttribute('data-amenity-name');
        
        if (!confirm(`Are you sure you want to delete "${amenityName}"? This action cannot be undone.`)) {
            return;
        }
        
        try {
            const response = await fetch('../actions/delete_amenity.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `amenity_id=${amenityId}`
            });
            
            const data = await response.json();
            
            if (data.success) {
                this.showAlert(data.message, 'success');
                setTimeout(() => {
                    location.reload();
                }, 1000);
            } else {
                this.showAlert(data.message, 'danger');
            }
        } catch (error) {
            console.error('Error:', error);
            this.showAlert('Error deleting amenity', 'danger');
        }
    }

    handleViewBookings(event) {
        const amenityId = event.currentTarget.getAttribute('data-amenity-id');
        // Redirect to bookings page or show bookings modal
        window.location.href = `../admin/amenity_bookings.php?amenity_id=${amenityId}`;
    }

    async handleAddAmenity(event) {
        event.preventDefault();
        
        const form = event.target;
        const formData = new FormData(form);
        
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: formData
            });
            
            const data = await response.json();
            
            if (data.success) {
                this.showAlert(data.message, 'success');
                const modal = bootstrap.Modal.getInstance(document.getElementById('addAmenityModal'));
                modal.hide();
                setTimeout(() => {
                    location.reload();
                }, 1500);
            } else {
                this.showAlert(data.message, 'danger');
            }
        } catch (error) {
            console.error('Error:', error);
            this.showAlert('Error adding amenity', 'danger');
        }
    }

    showAlert(message, type) {
        // Remove existing alerts
        const existingAlert = document.querySelector('.alert-message');
        if (existingAlert) {
            existingAlert.remove();
        }

        // Create new alert
        const alert = document.createElement('div');
        alert.className = `alert alert-${type} alert-message`;
        alert.innerHTML = `
            <div class="d-flex align-items-center">
                <i class="fas fa-${type === 'success' ? 'check' : 'exclamation'}-circle me-2"></i>
                <span>${message}</span>
            </div>
        `;

        document.body.appendChild(alert);

        // Remove alert after 5 seconds
        setTimeout(() => {
            if (alert.parentNode) {
                alert.remove();
            }
        }, 5000);
    }
}

// Initialize the amenity manager when the page loads
document.addEventListener('DOMContentLoaded', function() {
    new AmenityManager();
});