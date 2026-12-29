<template>
  <div>
    <!-- Page Header with Permission-Gated Primary Actions -->
    <PageHeader title="Staff Directory" :info="MODULE_INFO.staffDirectory">
      <template #actions>
        <div class="d-flex flex-wrap align-center ga-2">
          <v-btn
            v-if="canCreateUsers"
            prepend-icon="mdi-account-key-outline"
            variant="tonal"
            color="primary"
            class="text-none font-weight-semibold px-4"
            height="40"
            @click="openCreateAccountDialog"
          >
            Create Login Account
          </v-btn>

          <v-btn
            v-if="canManageStaff"
            prepend-icon="mdi-plus"
            class="btn-gold px-4"
            height="40"
            @click="openAddDialog"
          >
            Add Staff Member
          </v-btn>
        </div>
      </template>
    </PageHeader>

    <!-- Global Summary Cards (derived from backend aggregate summary metadata) -->
    <v-row dense class="mb-4">
      <v-col
        v-for="card in staffSummaryStats"
        :key="card.id"
        cols="12"
        sm="6"
        lg="3"
      >
        <v-card class="resotel-card pa-4 h-100 d-flex align-center justify-space-between">
          <div>
            <div class="text-caption text-medium-emphasis font-weight-medium text-uppercase mb-1">
              {{ card.title }}
            </div>
            <div class="text-h4 font-weight-bold kpi-value" style="letter-spacing: -0.02em; line-height: 1.15">
              {{ card.value }}
            </div>
          </div>

          <div
            class="summary-icon-box d-flex align-center justify-center rounded-lg flex-shrink-0"
            :style="{
              backgroundColor: isDark && card.darkIconBg ? card.darkIconBg : card.iconBg,
            }"
          >
            <v-icon
              :icon="card.icon"
              :color="isDark && card.darkIconColor ? card.darkIconColor : card.iconColor"
              size="22"
            />
          </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Main Staff Directory Card -->
    <v-card class="resotel-card pa-4 pa-sm-5">
      <!-- Toolbar: Employment Status Filter Pills + Department / Account / Search -->
      <div class="d-flex flex-column flex-xl-row align-stretch align-xl-center justify-space-between ga-3 mb-4">
        <div class="d-flex flex-wrap align-center ga-1">
          <v-btn
            v-for="opt in statusFilterOptions"
            :key="opt.value"
            size="small"
            :variant="selectedStatus === opt.value ? 'flat' : 'tonal'"
            :class="['filter-pill', selectedStatus === opt.value ? 'btn-gold' : '']"
            class="text-none font-weight-semibold px-3"
            @click="handleStatusFilter(opt.value)"
          >
            {{ opt.title }}
            <span class="ml-1 text-caption" :style="{ opacity: selectedStatus === opt.value ? 0.92 : 0.72 }">
              ({{ getStatusCount(opt.value) }})
            </span>
          </v-btn>
        </div>

        <div class="d-flex flex-column flex-sm-row align-stretch align-sm-center ga-2">
          <v-select
            v-model="selectedDepartment"
            :items="departmentFilterItems"
            item-title="title"
            item-value="value"
            density="compact"
            variant="outlined"
            hide-details
            style="min-width: 170px"
            @update:model-value="handleFilterChange"
          />

          <v-select
            v-model="selectedAccountFilter"
            :items="ACCOUNT_FILTER_OPTIONS"
            item-title="title"
            item-value="value"
            density="compact"
            variant="outlined"
            hide-details
            style="min-width: 165px"
            @update:model-value="handleFilterChange"
          />

          <v-text-field
            v-model="searchQuery"
            placeholder="Search staff..."
            prepend-inner-icon="mdi-magnify"
            density="compact"
            variant="outlined"
            hide-details
            clearable
            style="min-width: 190px"
          />

          <v-btn
            v-if="hasActiveFilters"
            variant="text"
            color="secondary"
            size="small"
            class="text-none font-weight-semibold"
            @click="resetFilters"
          >
            Reset
          </v-btn>
        </div>
      </div>

      <!-- Load Error Alert -->
      <v-alert
        v-if="loadError"
        type="error"
        variant="tonal"
        density="compact"
        class="mb-4"
      >
        <div class="d-flex align-center justify-space-between ga-2">
          <span class="text-body-2">{{ loadError }}</span>
          <v-btn size="x-small" variant="text" color="error" class="text-none" @click="loadStaff">
            Retry
          </v-btn>
        </div>
      </v-alert>

      <!-- Loading Indicator -->
      <v-progress-linear
        v-if="isLoading"
        indeterminate
        color="secondary"
        height="2"
        class="mb-2 rounded"
      />

      <!-- Staff Directory Table -->
      <v-table class="resotel-table">
        <thead>
          <tr>
            <th>Employee #</th>
            <th>Name</th>
            <th>Department</th>
            <th>Position</th>
            <th>Contact</th>
            <th>Account</th>
            <th>Status</th>
            <th class="text-right">Actions</th>
          </tr>
        </thead>
        <tbody>
          <template v-if="isLoading && staffProfiles.length === 0">
            <tr>
              <td colspan="8" class="text-center py-8 text-medium-emphasis">
                Loading staff directory...
              </td>
            </tr>
          </template>

          <template v-else-if="staffProfiles.length > 0">
            <tr
              v-for="staff in staffProfiles"
              :key="staff.id"
              class="clickable-row"
              tabindex="0"
              role="button"
              :aria-label="`View profile for ${staff.full_name}`"
              @click="openViewDialog(staff)"
              @keydown="onClickableRowKeydown($event, () => openViewDialog(staff))"
            >
              <td class="font-weight-semibold text-no-wrap text-medium-emphasis">
                {{ staff.employee_number }}
              </td>

              <td class="font-weight-semibold">
                <span class="clickable-row__title">{{ staff.full_name }}</span>
              </td>

              <td class="text-no-wrap">
                {{ staff.department_label || getDepartmentLabel(staff.department) }}
              </td>

              <td class="text-medium-emphasis">
                {{ staff.position || '—' }}
              </td>

              <td class="text-no-wrap text-medium-emphasis">
                {{ staff.contact_number || '—' }}
              </td>

              <td class="text-no-wrap">
                <v-chip
                  v-if="staff.has_user_account"
                  size="x-small"
                  color="info"
                  variant="tonal"
                  prepend-icon="mdi-account-key-outline"
                  class="font-weight-semibold"
                >
                  {{ staff.user?.role_label || 'System User' }}
                </v-chip>
                <span v-else class="text-caption text-medium-emphasis">Non-Login</span>
              </td>

              <td>
                <StatusChip
                  :status="staff.employment_status"
                  :label="staff.employment_status_label"
                />
              </td>

              <td class="text-right text-no-wrap">
                <template v-if="canManageStaff">
                  <v-btn
                    size="small"
                    variant="text"
                    color="secondary"
                    class="text-none font-weight-semibold"
                    @click.stop="openEditDialog(staff)"
                  >
                    Edit
                  </v-btn>

                  <span class="d-inline-block" @click.stop>
                    <v-menu location="bottom end">
                      <template #activator="{ props }">
                        <v-btn
                          v-bind="props"
                          icon="mdi-dots-vertical"
                          variant="text"
                          size="small"
                          color="medium-emphasis"
                          aria-label="More staff actions"
                        />
                      </template>
                      <v-card min-width="190" class="resotel-card pa-1">
                        <v-list density="compact">
                          <v-list-item
                            prepend-icon="mdi-pencil-outline"
                            title="Edit Profile"
                            @click="openEditDialog(staff)"
                          />
                          <v-list-item
                            v-if="staff.employment_status !== 'inactive'"
                            prepend-icon="mdi-account-off-outline"
                            title="Mark Inactive"
                            base-color="warning"
                            @click="promptStatusChange(staff, 'inactive')"
                          />
                          <v-list-item
                            v-else
                            prepend-icon="mdi-account-check-outline"
                            title="Mark Active"
                            base-color="success"
                            @click="quickSetStatus(staff, 'active')"
                          />
                          <v-divider class="my-1" />
                          <v-list-item
                            prepend-icon="mdi-trash-can-outline"
                            title="Delete (Archive)"
                            base-color="error"
                            @click="promptDeleteStaff(staff)"
                          />
                        </v-list>
                      </v-card>
                    </v-menu>
                  </span>
                </template>
                <template v-else>
                  <v-btn
                    size="small"
                    variant="text"
                    color="secondary"
                    class="text-none font-weight-semibold"
                    @click.stop="openViewDialog(staff)"
                  >
                    View
                  </v-btn>
                </template>
              </td>
            </tr>
          </template>

          <tr v-else>
            <td colspan="8" class="text-center py-8 text-medium-emphasis">
              <v-icon icon="mdi-account-group-outline" size="28" class="mb-2 d-block mx-auto" />
              <template v-if="isTrueEmpty">
                <div class="font-weight-semibold text-high-emphasis mb-1">No staff profiles yet</div>
                <div class="text-caption mb-3">
                  Add housekeeping, maintenance, and hotel staff profiles so employees can be tracked and assigned to tasks.
                </div>
                <v-btn
                  v-if="canManageStaff"
                  size="small"
                  class="btn-gold text-none px-4"
                  prepend-icon="mdi-plus"
                  @click="openAddDialog"
                >
                  Add Staff Member
                </v-btn>
              </template>
              <template v-else>
                No staff profiles match your search or filters.
                <div class="mt-2">
                  <v-btn
                    size="small"
                    variant="text"
                    color="secondary"
                    class="text-none"
                    @click="resetFilters"
                  >
                    Reset Filters
                  </v-btn>
                </div>
              </template>
            </td>
          </tr>
        </tbody>
      </v-table>

      <!-- Server-Side Pagination Footer -->
      <v-divider class="mt-2 mb-3" />
      <div class="d-flex flex-column flex-sm-row align-center justify-space-between ga-3">
        <div class="text-caption text-medium-emphasis">
          Showing <span class="font-weight-semibold">{{ paginationRangeText }}</span> of
          <span class="font-weight-semibold">{{ meta.total }}</span>
        </div>

        <div class="d-flex align-center ga-3">
          <div class="d-flex align-center ga-2">
            <span class="text-caption text-medium-emphasis">Rows:</span>
            <v-select
              v-model="itemsPerPage"
              :items="[5, 10, 15, 25]"
              density="compact"
              variant="outlined"
              hide-details
              style="width: 78px"
              @update:model-value="handlePerPageChange"
            />
          </div>

          <v-pagination
            v-model="currentPage"
            :length="meta.last_page"
            :total-visible="5"
            density="comfortable"
            active-color="secondary"
            size="small"
            @update:model-value="loadStaff"
          />
        </div>
      </div>
    </v-card>

    <!-- Add / Edit Staff Profile Dialog -->
    <v-dialog v-model="formDialog" max-width="620" persistent>
      <v-card class="resotel-card pa-5">
        <div class="d-flex align-center justify-space-between mb-3">
          <h3 class="text-h6 font-weight-bold">
            {{ isEditMode ? 'Edit Staff Profile' : 'Add Staff Member' }}
          </h3>
          <v-btn icon="mdi-close" variant="text" size="small" :disabled="isSubmitting" @click="closeFormDialog" />
        </div>

        <v-divider class="mb-4" />

        <v-alert
          v-if="formError"
          type="error"
          variant="tonal"
          density="compact"
          class="mb-4 text-body-2"
          closable
          @click:close="formError = ''"
        >
          {{ formError }}
        </v-alert>

        <v-alert
          v-if="isEditMode && editingStaff?.has_user_account"
          type="info"
          variant="tonal"
          density="compact"
          class="mb-4 text-caption"
        >
          Linked system account: <strong>{{ editingStaff.user?.name }}</strong> ({{ editingStaff.user?.email }} — {{ editingStaff.user?.role_label }}). Account linking is read-only here; linked profiles cannot be moved to Housekeeping or Maintenance.
        </v-alert>

        <v-form ref="formRef" @submit.prevent="handleSaveStaff">
          <v-row dense>
            <v-col cols="12" sm="4">
              <label class="text-caption font-weight-semibold d-block mb-1">
                First Name *
              </label>
              <v-text-field
                v-model="formData.first_name"
                placeholder="e.g., Elena"
                maxlength="100"
                :rules="rules.firstName"
                :error-messages="fieldErrors.first_name"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('first_name')"
              />
            </v-col>

            <v-col cols="12" sm="4">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Middle Name
              </label>
              <v-text-field
                v-model="formData.middle_name"
                placeholder="Optional"
                maxlength="100"
                :error-messages="fieldErrors.middle_name"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('middle_name')"
              />
            </v-col>

            <v-col cols="12" sm="4">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Last Name *
              </label>
              <v-text-field
                v-model="formData.last_name"
                placeholder="e.g., Mendoza"
                maxlength="100"
                :rules="rules.lastName"
                :error-messages="fieldErrors.last_name"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('last_name')"
              />
            </v-col>

            <v-col cols="12" sm="6">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Department *
              </label>
              <v-select
                v-model="formData.department"
                :items="selectableDepartmentsForForm"
                item-title="title"
                item-value="value"
                :rules="rules.required"
                :error-messages="fieldErrors.department || fieldErrors.user_id"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('department'); clearFieldError('user_id')"
              />
            </v-col>

            <v-col cols="12" sm="6">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Employment Status *
              </label>
              <v-select
                v-model="formData.employment_status"
                :items="EMPLOYMENT_STATUS_OPTIONS"
                item-title="title"
                item-value="value"
                :rules="rules.required"
                :error-messages="fieldErrors.employment_status"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('employment_status')"
              />
            </v-col>

            <v-col cols="12" sm="6">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Employee Number {{ isEditMode ? '*' : '(Optional — auto-generated)' }}
              </label>
              <v-text-field
                v-model="formData.employee_number"
                :placeholder="isEditMode ? 'e.g., EMP-0001' : 'Leave blank for EMP-0001'"
                maxlength="30"
                :rules="isEditMode ? rules.employeeNumberEdit : rules.employeeNumberCreate"
                :error-messages="fieldErrors.employee_number"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('employee_number')"
              />
            </v-col>

            <v-col cols="12" sm="6">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Position / Title
              </label>
              <v-text-field
                v-model="formData.position"
                placeholder="e.g., Room Attendant, HVAC Technician"
                maxlength="100"
                :error-messages="fieldErrors.position"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('position')"
              />
            </v-col>

            <v-col cols="12" sm="6">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Contact Number
              </label>
              <PhilippinePhoneInput
                v-model="formData.contact_number"
                :required="false"
                density="comfortable"
                :error-messages="fieldErrors.contact_number"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('contact_number')"
              />
            </v-col>

            <v-col cols="12" sm="6">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Hire Date
              </label>
              <v-text-field
                v-model="formData.hire_date"
                type="date"
                :error-messages="fieldErrors.hire_date"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('hire_date')"
              />
            </v-col>

            <v-col cols="12">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Notes (Optional)
              </label>
              <v-textarea
                v-model="formData.notes"
                variant="outlined"
                density="comfortable"
                rows="2"
                maxlength="2000"
                hide-details="auto"
                placeholder="Shift schedule, skills, or operational notes..."
                :error-messages="fieldErrors.notes"
                :disabled="isSubmitting"
                @update:model-value="clearFieldError('notes')"
              />
            </v-col>
          </v-row>

          <v-divider class="my-4" />

          <div class="d-flex justify-end ga-2">
            <v-btn variant="text" class="text-none" :disabled="isSubmitting" @click="closeFormDialog">
              Cancel
            </v-btn>
            <v-btn type="submit" class="btn-gold px-5" :loading="isSubmitting">
              {{ isEditMode ? 'Save Changes' : 'Add Staff Member' }}
            </v-btn>
          </div>
        </v-form>
      </v-card>
    </v-dialog>

    <!-- Admin-Only Create System Login Account Dialog -->
    <v-dialog v-if="canCreateUsers" v-model="accountDialog" max-width="600" persistent>
      <v-card class="resotel-card staff-account-dialog-card pa-5">
        <div class="d-flex align-center justify-space-between mb-3">
          <div>
            <h3 class="text-h6 font-weight-bold">Create Login Account</h3>
            <div class="text-caption text-medium-emphasis">
              Provision system access for Hotel Manager or Front Desk personnel.
            </div>
          </div>
          <v-btn
            icon="mdi-close"
            variant="text"
            size="small"
            :disabled="isCreatingAccount"
            @click="closeCreateAccountDialog"
          />
        </div>

        <v-divider class="mb-4" />

        <v-alert
          v-if="accountFormError"
          type="error"
          variant="tonal"
          density="compact"
          class="mb-4 text-body-2"
          closable
          @click:close="accountFormError = ''"
        >
          {{ accountFormError }}
        </v-alert>

        <v-form ref="accountFormRef" @submit.prevent="handleCreateAccount">
          <v-row dense>
            <v-col cols="12">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Full Name *
              </label>
              <v-text-field
                v-model="accountForm.name"
                placeholder="e.g., Elena Mendoza"
                maxlength="120"
                :rules="accountRules.name"
                :error-messages="accountFieldErrors.name"
                :disabled="isCreatingAccount"
                @update:model-value="clearAccountFieldError('name')"
              />
            </v-col>

            <v-col cols="12" sm="6">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Email Address *
              </label>
              <v-text-field
                v-model="accountForm.email"
                type="email"
                placeholder="e.g., elena@resotel.hotel"
                autocomplete="off"
                maxlength="160"
                :rules="accountRules.email"
                :error-messages="accountFieldErrors.email"
                :disabled="isCreatingAccount"
                @update:model-value="clearAccountFieldError('email')"
              />
            </v-col>

            <v-col cols="12" sm="6">
              <label class="text-caption font-weight-semibold d-block mb-1">
                System Role *
              </label>
              <v-select
                v-model="accountForm.role"
                :items="PROVISIONABLE_ROLE_OPTIONS"
                item-title="title"
                item-value="value"
                :rules="accountRules.role"
                :error-messages="accountFieldErrors.role"
                :disabled="isCreatingAccount"
                @update:model-value="clearAccountFieldError('role')"
              />
            </v-col>

            <v-col cols="12" sm="6">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Password *
              </label>
              <v-text-field
                v-model="accountForm.password"
                :type="showAccountPassword ? 'text' : 'password'"
                placeholder="Min 8 chars, mixed case & number"
                autocomplete="new-password"
                :append-inner-icon="showAccountPassword ? 'mdi-eye-off-outline' : 'mdi-eye-outline'"
                :rules="accountRules.password"
                :error-messages="accountFieldErrors.password"
                :disabled="isCreatingAccount"
                @click:append-inner="showAccountPassword = !showAccountPassword"
                @update:model-value="clearAccountFieldError('password')"
              />
            </v-col>

            <v-col cols="12" sm="6">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Confirm Password *
              </label>
              <v-text-field
                v-model="accountForm.password_confirmation"
                :type="showAccountConfirmPassword ? 'text' : 'password'"
                placeholder="Re-enter password"
                autocomplete="new-password"
                :append-inner-icon="showAccountConfirmPassword ? 'mdi-eye-off-outline' : 'mdi-eye-outline'"
                :rules="accountRules.passwordConfirmation"
                :error-messages="accountFieldErrors.password_confirmation"
                :disabled="isCreatingAccount"
                @click:append-inner="showAccountConfirmPassword = !showAccountConfirmPassword"
                @update:model-value="clearAccountFieldError('password_confirmation')"
              />
            </v-col>

            <v-col cols="12">
              <label class="text-caption font-weight-semibold d-block mb-1">
                Link to Staff Profile (Optional)
              </label>
              <v-select
                v-model="accountForm.staff_profile_id"
                :items="eligibleUnlinkedProfileOptions"
                item-title="title"
                item-value="value"
                placeholder="Leave unlinked or choose an eligible employee profile"
                clearable
                :loading="isLoadingEligibleProfiles"
                :disabled="isCreatingAccount"
                :error-messages="accountFieldErrors.staff_profile_id"
                hint="Only unlinked Administration, Management, and Front Office profiles can be linked. Housekeeping and Maintenance remain non-login directory records."
                persistent-hint
                @update:model-value="handleEligibleProfileSelected"
              />
            </v-col>

            <v-col cols="12" class="pt-2">
              <v-switch
                v-model="accountForm.is_active"
                color="secondary"
                density="compact"
                hide-details
                :disabled="isCreatingAccount"
                label="Account Active (allow immediate sign-in)"
              />
            </v-col>
          </v-row>

          <v-divider class="my-4" />

          <div class="d-flex justify-end ga-2">
            <v-btn
              variant="text"
              class="text-none"
              :disabled="isCreatingAccount"
              @click="closeCreateAccountDialog"
            >
              Cancel
            </v-btn>
            <v-btn type="submit" class="btn-gold px-5" :loading="isCreatingAccount">
              Create Login Account
            </v-btn>
          </div>
        </v-form>
      </v-card>
    </v-dialog>

    <!-- View Staff Profile Details Dialog -->
    <v-dialog v-model="viewDialog" max-width="500">
      <v-card v-if="viewingStaff" class="resotel-card pa-5">
        <div class="d-flex align-center justify-space-between mb-3">
          <div>
            <div class="text-caption text-medium-emphasis">{{ viewingStaff.employee_number }}</div>
            <h3 class="text-h6 font-weight-bold">{{ viewingStaff.full_name }}</h3>
          </div>
          <v-btn icon="mdi-close" variant="text" size="small" @click="viewDialog = false" />
        </div>

        <v-divider class="mb-4" />

        <div class="d-flex flex-column ga-3 text-body-2">
          <div class="d-flex justify-space-between align-center">
            <span class="text-medium-emphasis">Employment Status</span>
            <StatusChip
              :status="viewingStaff.employment_status"
              :label="viewingStaff.employment_status_label"
            />
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Department</span>
            <span class="font-weight-semibold">
              {{ viewingStaff.department_label || getDepartmentLabel(viewingStaff.department) }}
            </span>
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Position</span>
            <span class="font-weight-semibold">{{ viewingStaff.position || '—' }}</span>
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Contact Number</span>
            <span class="font-weight-semibold">{{ viewingStaff.contact_number || '—' }}</span>
          </div>
          <div class="d-flex justify-space-between">
            <span class="text-medium-emphasis">Hire Date</span>
            <span class="font-weight-semibold">{{ viewingStaff.hire_date || '—' }}</span>
          </div>

          <!-- Read-only Linked System Account Section -->
          <div>
            <div class="text-medium-emphasis mb-1">System Login Account</div>
            <div class="staff-detail-box pa-3 rounded-lg text-body-2">
              <template v-if="viewingStaff.has_user_account && viewingStaff.user">
                <div class="font-weight-semibold">{{ viewingStaff.user.name }}</div>
                <div class="text-caption text-medium-emphasis">
                  {{ viewingStaff.user.email }} · {{ viewingStaff.user.role_label || viewingStaff.user.role }}
                  ({{ viewingStaff.user.is_active ? 'Active' : 'Inactive' }})
                </div>
              </template>
              <template v-else-if="viewingStaff.has_user_account">
                <span class="text-medium-emphasis">
                  System login account linked (account details restricted).
                </span>
              </template>
              <template v-else>
                <span class="text-medium-emphasis">
                  No system login account (non-login hotel employee record).
                </span>
              </template>
            </div>
          </div>

          <div>
            <div class="text-medium-emphasis mb-1">Notes</div>
            <div
              class="staff-detail-box staff-detail-box--prewrap pa-3 rounded-lg text-body-2"
              :class="{ 'text-medium-emphasis': !viewingStaff.notes }"
            >
              {{ viewingStaff.notes || 'No notes recorded.' }}
            </div>
          </div>
        </div>

        <v-divider class="my-4" />

        <div class="d-flex justify-end ga-2">
          <v-btn variant="text" class="text-none" @click="viewDialog = false">
            Close
          </v-btn>
          <v-btn
            v-if="canManageStaff"
            class="btn-gold"
            prepend-icon="mdi-pencil-outline"
            @click="switchFromViewToEdit(viewingStaff)"
          >
            Edit
          </v-btn>
        </div>
      </v-card>
    </v-dialog>

    <!-- Deactivate Employment Status Confirmation Dialog -->
    <v-dialog v-model="confirmStatusDialog" max-width="440" persistent>
      <v-card v-if="pendingStatusTarget" class="resotel-card pa-5">
        <div class="d-flex align-center ga-3 mb-3">
          <v-avatar color="warning" variant="tonal" size="40">
            <v-icon icon="mdi-account-off-outline" size="22" />
          </v-avatar>
          <div>
            <h3 class="text-subtitle-1 font-weight-bold">
              Mark Staff Profile Inactive?
            </h3>
            <span class="text-caption text-medium-emphasis">
              {{ pendingStatusTarget.staff.full_name }} ({{ pendingStatusTarget.staff.employee_number }})
            </span>
          </div>
        </div>

        <v-alert
          v-if="actionDialogError"
          type="error"
          variant="tonal"
          density="compact"
          class="mb-3 text-body-2"
        >
          {{ actionDialogError }}
        </v-alert>

        <p class="text-body-2 text-medium-emphasis mb-4">
          Inactive staff members cannot be assigned to new housekeeping tasks or maintenance requests while preserving all historical task records.
        </p>

        <div class="d-flex justify-end ga-2">
          <v-btn variant="text" class="text-none" :disabled="isSubmitting" @click="cancelStatusChange">
            Cancel
          </v-btn>
          <v-btn
            color="warning"
            variant="flat"
            class="text-none font-weight-semibold px-4"
            :loading="isSubmitting"
            @click="confirmStatusChange"
          >
            Mark Inactive
          </v-btn>
        </div>
      </v-card>
    </v-dialog>

    <!-- Guarded Soft-Delete Confirmation Dialog -->
    <v-dialog v-model="confirmDeleteDialog" max-width="460" persistent>
      <v-card v-if="pendingDeleteTarget" class="resotel-card pa-5">
        <div class="d-flex align-center ga-3 mb-3">
          <v-avatar color="error" variant="tonal" size="40">
            <v-icon icon="mdi-trash-can-outline" size="22" />
          </v-avatar>
          <div>
            <h3 class="text-subtitle-1 font-weight-bold">
              Delete Staff Profile?
            </h3>
            <span class="text-caption text-medium-emphasis">
              {{ pendingDeleteTarget.full_name }} ({{ pendingDeleteTarget.employee_number }})
            </span>
          </div>
        </div>

        <v-alert
          v-if="actionDialogError"
          type="error"
          variant="tonal"
          density="compact"
          class="mb-3 text-body-2"
        >
          {{ actionDialogError }}
        </v-alert>

        <p class="text-body-2 text-medium-emphasis mb-4">
          This archives <strong>{{ pendingDeleteTarget.full_name }}</strong>. Deletion is blocked if open housekeeping tasks or maintenance requests are assigned to this employee. Mark them <strong>Inactive</strong> or <strong>Terminated</strong> instead to retire their record while keeping it visible.
        </p>

        <div class="d-flex justify-end ga-2">
          <v-btn variant="text" class="text-none" :disabled="isSubmitting" @click="cancelDelete">
            Cancel
          </v-btn>
          <v-btn
            color="error"
            variant="flat"
            class="text-none font-weight-semibold px-4"
            :loading="isSubmitting"
            @click="confirmDelete"
          >
            Delete
          </v-btn>
        </div>
      </v-card>
    </v-dialog>

    <!-- Feedback Snackbar -->
    <v-snackbar
      v-model="snackbar.show"
      :color="snackbar.type === 'error' ? 'error' : 'primary'"
      location="bottom end"
      timeout="3500"
      rounded="lg"
    >
      <div class="d-flex align-center ga-2">
        <v-icon
          :icon="snackbar.type === 'error' ? 'mdi-alert-circle' : 'mdi-check-circle'"
          :color="snackbar.type === 'error' ? 'white' : '#EFBF04'"
          size="20"
        />
        <span class="text-body-2 font-weight-medium">{{ snackbar.message }}</span>
      </div>
      <template #actions>
        <v-btn
          variant="text"
          size="small"
          :color="snackbar.type === 'error' ? 'white' : 'secondary'"
          class="text-none"
          @click="snackbar.show = false"
        >
          Dismiss
        </v-btn>
      </template>
    </v-snackbar>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import PageHeader from '@/components/common/PageHeader.vue'
import { MODULE_INFO } from '@/constants/moduleInfo'
import StatusChip from '@/components/common/StatusChip.vue'
import PhilippinePhoneInput from '@/components/common/PhilippinePhoneInput.vue'
import { onClickableRowKeydown } from '@/composables/useClickableRow'
import { useAppTheme } from '@/composables/useAppTheme'
import { useAuth } from '@/composables/useAuth'
import { parseApiError } from '@/services/errorUtils'
import { listStaffProfiles } from '@/services/staffProfilesService'
import { createUserAccount } from '@/services/usersService'
import {
  useStaffProfilesApi,
  STAFF_DEPARTMENT_OPTIONS,
  EMPLOYMENT_STATUS_OPTIONS,
  ACCOUNT_FILTER_OPTIONS,
  NON_LOGIN_DEPARTMENTS,
  getDepartmentLabel,
} from '@/composables/useStaffProfilesApi'

const { isDark } = useAppTheme()
const { can } = useAuth()
const canManageStaff = computed(() => can('staff_profiles.manage'))
const canCreateUsers = computed(() => can('users.create'))

const PROVISIONABLE_ROLE_OPTIONS = [
  { title: 'Hotel Manager', value: 'manager' },
  { title: 'Front Desk Staff', value: 'front_desk' },
]

const {
  staffProfiles,
  summary,
  meta,
  staffSummaryStats,
  isLoading,
  isSubmitting,
  loadError,
  fetchStaffProfiles,
  createStaffProfile,
  updateStaffProfile,
  deleteStaffProfile,
} = useStaffProfilesApi()

// Filters & Server Pagination
const statusFilterOptions = [
  { title: 'All', value: 'all' },
  ...EMPLOYMENT_STATUS_OPTIONS,
]
const departmentFilterItems = [
  { title: 'All Departments', value: 'all' },
  ...STAFF_DEPARTMENT_OPTIONS,
]

const selectedStatus = ref('all')
const selectedDepartment = ref('all')
const selectedAccountFilter = ref('all')
const searchQuery = ref('')
const currentPage = ref(1)
const itemsPerPage = ref(10)

let searchDebounceTimer = null
let skipNextSearchWatch = false

const hasActiveFilters = computed(
  () =>
    selectedStatus.value !== 'all' ||
    selectedDepartment.value !== 'all' ||
    selectedAccountFilter.value !== 'all' ||
    Boolean(searchQuery.value && searchQuery.value.trim())
)

const isTrueEmpty = computed(() => summary.value.total === 0 && !hasActiveFilters.value)

function getStatusCount(statusValue) {
  if (statusValue === 'all') return summary.value.total
  return summary.value[statusValue] ?? 0
}

const paginationRangeText = computed(() => {
  if (!meta.value.total || meta.value.total === 0) return '0–0'
  return `${meta.value.from}–${meta.value.to}`
})

async function loadStaff() {
  const params = {
    page: currentPage.value,
    per_page: itemsPerPage.value,
  }
  if (selectedStatus.value !== 'all') {
    params.employment_status = selectedStatus.value
  }
  if (selectedDepartment.value !== 'all') {
    params.department = selectedDepartment.value
  }
  if (selectedAccountFilter.value !== 'all') {
    params.has_account = selectedAccountFilter.value
  }
  const trimmedSearch = String(searchQuery.value || '').trim()
  if (trimmedSearch) {
    params.search = trimmedSearch
  }

  const res = await fetchStaffProfiles(params)
  if (res && currentPage.value > meta.value.last_page) {
    currentPage.value = meta.value.last_page
    await loadStaff()
  }
}

function handleStatusFilter(statusValue) {
  selectedStatus.value = statusValue
  currentPage.value = 1
  loadStaff()
}

function handleFilterChange() {
  currentPage.value = 1
  loadStaff()
}

function handlePerPageChange() {
  currentPage.value = 1
  loadStaff()
}

function resetFilters() {
  if (searchDebounceTimer) clearTimeout(searchDebounceTimer)
  if (searchQuery.value !== '') {
    skipNextSearchWatch = true
  }
  selectedStatus.value = 'all'
  selectedDepartment.value = 'all'
  selectedAccountFilter.value = 'all'
  searchQuery.value = ''
  currentPage.value = 1
  loadStaff()
}

watch(searchQuery, () => {
  if (skipNextSearchWatch) {
    skipNextSearchWatch = false
    return
  }
  if (searchDebounceTimer) clearTimeout(searchDebounceTimer)
  searchDebounceTimer = setTimeout(() => {
    currentPage.value = 1
    loadStaff()
  }, 300)
})

onMounted(() => {
  loadStaff()
})

onBeforeUnmount(() => {
  if (searchDebounceTimer) clearTimeout(searchDebounceTimer)
})

// Snackbar Feedback
const snackbar = ref({
  show: false,
  message: '',
  type: 'success',
})

function showFeedback(message, type = 'success') {
  snackbar.value = { show: true, message, type }
}

// Add / Edit Form Dialog
const formDialog = ref(false)
const formRef = ref(null)
const isEditMode = ref(false)
const editingStaff = ref(null)
const formError = ref('')
const fieldErrors = ref({})

const formData = ref({
  employee_number: '',
  first_name: '',
  middle_name: '',
  last_name: '',
  department: 'housekeeping',
  position: '',
  contact_number: '',
  employment_status: 'active',
  hire_date: '',
  notes: '',
})

const selectableDepartmentsForForm = computed(() => {
  if (isEditMode.value && editingStaff.value?.has_user_account) {
    return STAFF_DEPARTMENT_OPTIONS.filter(
      (opt) => !NON_LOGIN_DEPARTMENTS.includes(opt.value)
    )
  }
  return STAFF_DEPARTMENT_OPTIONS
})

function clearFieldError(field) {
  if (fieldErrors.value[field]) {
    const next = { ...fieldErrors.value }
    delete next[field]
    fieldErrors.value = next
  }
}

const rules = {
  required: [(v) => Boolean(v) || 'This field is required.'],
  firstName: [
    (v) => Boolean(v && String(v).trim()) || 'First name is required.',
    (v) => String(v || '').trim().length <= 100 || 'Must not exceed 100 characters.',
  ],
  lastName: [
    (v) => Boolean(v && String(v).trim()) || 'Last name is required.',
    (v) => String(v || '').trim().length <= 100 || 'Must not exceed 100 characters.',
  ],
  employeeNumberCreate: [
    (v) => !v || String(v).trim().length <= 30 || 'Must not exceed 30 characters.',
  ],
  employeeNumberEdit: [
    (v) => Boolean(v && String(v).trim()) || 'Employee number is required.',
    (v) => String(v || '').trim().length <= 30 || 'Must not exceed 30 characters.',
  ],
}

function openAddDialog() {
  if (!canManageStaff.value) return
  isEditMode.value = false
  editingStaff.value = null
  formError.value = ''
  fieldErrors.value = {}
  formData.value = {
    employee_number: '',
    first_name: '',
    middle_name: '',
    last_name: '',
    department: 'housekeeping',
    position: '',
    contact_number: '',
    employment_status: 'active',
    hire_date: '',
    notes: '',
  }
  formDialog.value = true
}

function openEditDialog(staff) {
  if (!canManageStaff.value) return
  isEditMode.value = true
  editingStaff.value = staff
  formError.value = ''
  fieldErrors.value = {}
  formData.value = {
    employee_number: staff.employee_number || '',
    first_name: staff.first_name || '',
    middle_name: staff.middle_name || '',
    last_name: staff.last_name || '',
    department: staff.department || 'housekeeping',
    position: staff.position || '',
    contact_number: staff.contact_number || '',
    employment_status: staff.employment_status || 'active',
    hire_date: staff.hire_date || '',
    notes: staff.notes || '',
  }
  formDialog.value = true
}

function closeFormDialog() {
  formDialog.value = false
  formError.value = ''
  fieldErrors.value = {}
}

async function handleSaveStaff() {
  if (!formRef.value) return
  formError.value = ''
  fieldErrors.value = {}

  const { valid } = await formRef.value.validate()
  if (!valid) return

  const trimOrNull = (val) => {
    const trimmed = String(val ?? '').trim()
    return trimmed === '' ? null : trimmed
  }

  const payload = {
    first_name: String(formData.value.first_name || '').trim(),
    middle_name: trimOrNull(formData.value.middle_name),
    last_name: String(formData.value.last_name || '').trim(),
    department: formData.value.department,
    position: trimOrNull(formData.value.position),
    contact_number: trimOrNull(formData.value.contact_number),
    employment_status: formData.value.employment_status,
    hire_date: trimOrNull(formData.value.hire_date),
    notes: trimOrNull(formData.value.notes),
  }

  const empNumber = trimOrNull(formData.value.employee_number)
  if (isEditMode.value) {
    payload.employee_number = empNumber
  } else if (empNumber !== null) {
    payload.employee_number = empNumber
  }

  try {
    if (isEditMode.value && editingStaff.value) {
      const res = await updateStaffProfile(editingStaff.value.id, payload)
      showFeedback(res?.message || 'Staff profile updated successfully.')
    } else {
      const res = await createStaffProfile(payload)
      showFeedback(res?.message || 'Staff profile created successfully.')
    }

    formDialog.value = false
    await loadStaff()
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to save staff profile.')
    fieldErrors.value = parsed.firstFieldErrors
    formError.value = parsed.message
  }
}

// View Details Dialog
const viewDialog = ref(false)
const viewingStaff = ref(null)

function openViewDialog(staff) {
  viewingStaff.value = staff
  viewDialog.value = true
}

function switchFromViewToEdit(staff) {
  viewDialog.value = false
  openEditDialog(staff)
}

// Admin-Only Create Login Account Dialog
const accountDialog = ref(false)
const accountFormRef = ref(null)
const isCreatingAccount = ref(false)
const isLoadingEligibleProfiles = ref(false)
const eligibleUnlinkedProfiles = ref([])
const accountFormError = ref('')
const accountFieldErrors = ref({})
const showAccountPassword = ref(false)
const showAccountConfirmPassword = ref(false)

const accountForm = ref({
  name: '',
  email: '',
  role: 'front_desk',
  password: '',
  password_confirmation: '',
  staff_profile_id: null,
  is_active: true,
})

const eligibleUnlinkedProfileOptions = computed(() =>
  eligibleUnlinkedProfiles.value.map((profile) => ({
    value: profile.id,
    title: `${profile.full_name} (${profile.employee_number} · ${profile.department_label || getDepartmentLabel(profile.department)})`,
    full_name: profile.full_name,
  }))
)

const accountRules = {
  name: [
    (v) => Boolean(v && String(v).trim().length >= 2) || 'Full name must be at least 2 characters.',
    (v) => String(v || '').trim().length <= 120 || 'Must not exceed 120 characters.',
  ],
  email: [
    (v) => Boolean(v && String(v).trim()) || 'Email address is required.',
    (v) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(v || '').trim()) || 'Enter a valid email address.',
  ],
  role: [
    (v) => ['manager', 'front_desk'].includes(v) || 'Select Hotel Manager or Front Desk Staff.',
  ],
  password: [
    (v) =>
      Boolean(v && String(v).trim().length >= 12) ||
      'Password must be at least 12 characters (passphrases supported).',
    (v) => String(v || '').length <= 128 || 'Password must not exceed 128 characters.',
  ],
  passwordConfirmation: [
    (v) => Boolean(v) || 'Please confirm the password.',
    (v) => v === accountForm.value.password || 'Password confirmation does not match.',
  ],
}

function clearAccountFieldError(field) {
  if (accountFieldErrors.value[field]) {
    const next = { ...accountFieldErrors.value }
    delete next[field]
    accountFieldErrors.value = next
  }
}

function resetAccountFormState() {
  accountForm.value = {
    name: '',
    email: '',
    role: 'front_desk',
    password: '',
    password_confirmation: '',
    staff_profile_id: null,
    is_active: true,
  }
  accountFormError.value = ''
  accountFieldErrors.value = {}
  showAccountPassword.value = false
  showAccountConfirmPassword.value = false
}

async function fetchEligibleUnlinkedProfiles() {
  isLoadingEligibleProfiles.value = true
  try {
    const response = await listStaffProfiles({
      has_account: 'false',
      per_page: 100,
    })
    const rows = Array.isArray(response?.data) ? response.data : []
    eligibleUnlinkedProfiles.value = rows.filter(
      (profile) => !NON_LOGIN_DEPARTMENTS.includes(profile.department)
    )
  } catch {
    eligibleUnlinkedProfiles.value = []
  } finally {
    isLoadingEligibleProfiles.value = false
  }
}

function openCreateAccountDialog() {
  if (!canCreateUsers.value) return
  resetAccountFormState()
  accountDialog.value = true
  fetchEligibleUnlinkedProfiles()
}

function closeCreateAccountDialog() {
  if (isCreatingAccount.value) return
  accountDialog.value = false
  resetAccountFormState()
}

function handleEligibleProfileSelected(profileId) {
  clearAccountFieldError('staff_profile_id')
  if (!profileId) return
  const matched = eligibleUnlinkedProfiles.value.find((p) => p.id === profileId)
  if (matched && !String(accountForm.value.name || '').trim()) {
    accountForm.value.name = matched.full_name || ''
  }
}

async function handleCreateAccount() {
  if (!canCreateUsers.value || !accountFormRef.value || isCreatingAccount.value) return
  accountFormError.value = ''
  accountFieldErrors.value = {}

  const { valid } = await accountFormRef.value.validate()
  if (!valid) return

  const payload = {
    name: String(accountForm.value.name || '').trim(),
    email: String(accountForm.value.email || '').trim().toLowerCase(),
    role: accountForm.value.role,
    password: accountForm.value.password,
    password_confirmation: accountForm.value.password_confirmation,
    is_active: Boolean(accountForm.value.is_active),
    staff_profile_id: accountForm.value.staff_profile_id || null,
  }

  isCreatingAccount.value = true
  try {
    const res = await createUserAccount(payload)
    const createdName = res?.data?.name || payload.name
    const roleLabel =
      res?.data?.role_label ||
      PROVISIONABLE_ROLE_OPTIONS.find((opt) => opt.value === payload.role)?.title ||
      payload.role

    resetAccountFormState()
    accountDialog.value = false
    showFeedback(`Login account created for ${createdName} (${roleLabel}).`)
    await loadStaff()
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to create login account.')
    accountFieldErrors.value = parsed.firstFieldErrors
    accountFormError.value = parsed.message
  } finally {
    isCreatingAccount.value = false
  }
}

// Primary Status Deactivation / Reactivation & Secondary Guarded Delete
const confirmStatusDialog = ref(false)
const pendingStatusTarget = ref(null)
const confirmDeleteDialog = ref(false)
const pendingDeleteTarget = ref(null)
const actionDialogError = ref('')

function promptStatusChange(staff, nextStatus) {
  if (!canManageStaff.value) return
  pendingStatusTarget.value = { staff, nextStatus }
  actionDialogError.value = ''
  confirmStatusDialog.value = true
}

async function confirmStatusChange() {
  if (!pendingStatusTarget.value) return
  actionDialogError.value = ''

  try {
    const { staff, nextStatus } = pendingStatusTarget.value
    const res = await updateStaffProfile(staff.id, { employment_status: nextStatus })
    showFeedback(res?.message || `${staff.full_name} marked ${nextStatus}.`)
    confirmStatusDialog.value = false
    pendingStatusTarget.value = null
    await loadStaff()
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to update staff status.')
    actionDialogError.value = parsed.message
  }
}

function cancelStatusChange() {
  confirmStatusDialog.value = false
  pendingStatusTarget.value = null
  actionDialogError.value = ''
}

async function quickSetStatus(staff, nextStatus) {
  if (!canManageStaff.value) return
  try {
    const res = await updateStaffProfile(staff.id, { employment_status: nextStatus })
    showFeedback(res?.message || `${staff.full_name} marked ${nextStatus}.`)
    await loadStaff()
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to update staff status.')
    showFeedback(parsed.message, 'error')
  }
}

function promptDeleteStaff(staff) {
  if (!canManageStaff.value) return
  pendingDeleteTarget.value = staff
  actionDialogError.value = ''
  confirmDeleteDialog.value = true
}

async function confirmDelete() {
  if (!pendingDeleteTarget.value) return
  actionDialogError.value = ''

  try {
    const staff = pendingDeleteTarget.value
    const res = await deleteStaffProfile(staff.id)
    showFeedback(res?.message || `Staff profile ${staff.employee_number} deleted.`)
    confirmDeleteDialog.value = false
    pendingDeleteTarget.value = null
    await loadStaff()
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to delete staff profile.')
    actionDialogError.value = parsed.message
  }
}

function cancelDelete() {
  confirmDeleteDialog.value = false
  pendingDeleteTarget.value = null
  actionDialogError.value = ''
}
</script>

<style scoped>
.summary-icon-box {
  width: 42px;
  height: 42px;
}

.staff-account-dialog-card {
  background-color: rgb(var(--v-theme-surface)) !important;
  color: rgb(var(--v-theme-on-surface));
  opacity: 1 !important;
}

.staff-detail-box {
  background-color: rgb(var(--v-theme-surface-variant));
  color: rgb(var(--v-theme-on-surface));
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.staff-detail-box--prewrap {
  white-space: pre-wrap;
}
</style>
