/* ==========================================
   PrimeTech Cyber Cafe Management System - App JS
   ========================================== */

   // Global State Management
   let currentUser = null;
   let currentRole = null;
   let customerCache = [];
   let serviceCache = [];
   
   // Initialize App on DOM Load
   document.addEventListener('DOMContentLoaded', () => {
       const dateInput = document.getElementById('reportDate');
       if (dateInput) {
           const today = new Date();
           dateInput.value = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;
       }
       restoreSession();
   });

   async function restoreSession() {
       localStorage.removeItem('currentUser');
       localStorage.removeItem('currentRole');

       try {
           const data = await CyberCafeApi.request('get_session');
           if (
               data.status === 'success'
               && data.authenticated
               && ['admin', 'attendant', 'customer'].includes(data.role)
               && data.user
           ) {
               currentUser = data.user;
               currentRole = data.role;
               switchView(currentRole + 'View');
               return;
           }
       } catch (err) {
           console.error("Could not restore the server session:", err);
       }

       currentUser = null;
       currentRole = null;
       switchView('homeView');
   }
   
   // View Switcher Router
   function switchView(viewId) {
       document.querySelectorAll('.view-section').forEach(el => el.classList.add('hidden'));
       const targetView = document.getElementById(viewId);
       if (targetView) {
           targetView.classList.remove('hidden');
       }
   
       // Toggle Nav User Badge
       const userBadge = document.getElementById('navUserBadge');
       const userNameSpan = document.getElementById('navUserName');
       if (currentUser && userBadge && userNameSpan) {
           userBadge.classList.remove('hidden');
           userNameSpan.innerText = `${currentUser.full_name} (${currentRole.toUpperCase()})`;
       } else if (userBadge) {
           userBadge.classList.add('hidden');
       }
   
       // Trigger specific data loaders based on view
       if (viewId === 'adminView') {
           loadAdminData();
           loadAdminReports();
       }
       if (viewId === 'attendantView') {
           loadTerminals();
           loadCustomersList();
           loadPrintOrders();
           loadServices();
       }
       if (viewId === 'customerView') {
           loadCustomerDashboard();
       }
   }
   
   // Modal Controllers
   function openLoginModal(role) {
       const roleInput = document.getElementById('loginRoleInput');
       const modalTitle = document.getElementById('modalTitle');
       const modal = document.getElementById('loginModal');
       const passwordInput = document.getElementById('loginPassword');
       const toggleButton = document.getElementById('toggleLoginPassword');
       const icon = toggleButton && toggleButton.querySelector('i');
   
       if (roleInput) roleInput.value = role;
       if (modalTitle) modalTitle.innerText = `${role.toUpperCase()} Portal Login`;
       if (modal) modal.classList.remove('hidden');
       if (passwordInput) passwordInput.type = 'password';
       if (toggleButton) {
           toggleButton.setAttribute('aria-pressed', 'false');
           toggleButton.setAttribute('aria-label', 'Show password');
       }
       if (icon) {
           icon.classList.add('fa-eye');
           icon.classList.remove('fa-eye-slash');
       }
   }
   
   function closeLoginModal() {
       const modal = document.getElementById('loginModal');
       if (modal) modal.classList.add('hidden');
   }

   function toggleLoginPasswordVisibility() {
       const passwordInput = document.getElementById('loginPassword');
       const toggleButton = document.getElementById('toggleLoginPassword');
       const icon = toggleButton && toggleButton.querySelector('i');
       if (!passwordInput || !toggleButton || !icon) return;

       const isVisible = passwordInput.type === 'text';
       passwordInput.type = isVisible ? 'password' : 'text';
       toggleButton.setAttribute('aria-pressed', String(!isVisible));
       toggleButton.setAttribute('aria-label', isVisible ? 'Show password' : 'Hide password');
       icon.classList.toggle('fa-eye', isVisible);
       icon.classList.toggle('fa-eye-slash', !isVisible);
   }
   
   // Authentication Handler
   async function handleLoginSubmit(event) {
       event.preventDefault();
       const role = document.getElementById('loginRoleInput').value;
       const username = document.getElementById('loginUsername').value;
       const password = document.getElementById('loginPassword').value;
   
       try {
           const data = await CyberCafeApi.request('login', { role, username, password });
   
           if (data.status === 'success') {
               currentUser = data.user;
               currentRole = data.role;
               closeLoginModal();
               switchView(currentRole + 'View');
           } else {
               alert("Login failed: " + data.message);
           }
       } catch (err) {
           console.error("Connection error:", err);
           alert("Could not connect to XAMPP backend. Ensure Apache and MySQL are running.");
       }
   }
   
   // Logout Controller
   function logoutUser() {
       CyberCafeApi.request('logout').catch((err) => {
           console.error("Could not end the server session:", err);
       });
       localStorage.removeItem('currentUser');
       localStorage.removeItem('currentRole');
       currentUser = null;
       currentRole = null;
       closeLoginModal();
       switchView('homeView');
   }
   
   // Admin: Load Reports & Metrics
   async function loadAdminReports() {
       try {
           const reportDate = document.getElementById('reportDate');
           const data = await CyberCafeApi.request('get_reports', undefined, { date: reportDate && reportDate.value });
           if (data.status === 'success') {
               setElementText('adminTotalRev', 'Ksh ' + Number(data.metrics.total_revenue).toLocaleString());
               setElementText('adminTodayRev', 'Ksh ' + Number(data.metrics.today_revenue).toLocaleString());
               setElementText('adminActiveSess', data.metrics.active_sessions);
               setElementText('adminTotalTrans', data.metrics.total_transactions);
               renderTable('dailyTransactionsReport', ['Time', 'Type', 'Description', 'Customer', 'Amount', 'Payment'],
                   data.daily_transactions.map(row => [
                       formatDateTime(row.created_at), row.record_type, row.description, row.customer_name,
                       `Ksh ${formatAmount(row.amount)}`, row.payment_method
                   ]));
               renderTable('paymentsReport', ['Method', 'Payments', 'Total'],
                   data.payments.map(row => [row.payment_method, row.payment_count, `Ksh ${formatAmount(row.total_amount)}`]));
               renderTable('salesReport', ['Sale category', 'Transactions', 'Sales'],
                   data.sales.map(row => [row.category, row.sale_count, `Ksh ${formatAmount(row.total_amount)}`]));
               renderTable('serviceReport', ['Service', 'Quantity', 'Sales'],
                   data.services.map(row => [row.service_name, row.quantity, `Ksh ${formatAmount(row.total_amount)}`]));
               renderTable('computerUsageReport', ['Computer', 'Sessions', 'Allocated minutes', 'Session charges'],
                   data.computers.map(row => [row.terminal_name, row.session_count, row.allocated_minutes, `Ksh ${formatAmount(row.session_charges)}`]));
               renderTable('sessionsReport', ['Computer', 'Customer', 'Start', 'End', 'Minutes', 'Charge', 'Status'],
                   data.sessions.map(row => [
                       row.terminal_name, row.customer_name, formatDateTime(row.start_time),
                       row.end_time ? formatDateTime(row.end_time) : 'Active', row.allocated_minutes,
                       `Ksh ${formatAmount(row.session_cost)}`, row.session_status
                   ]));
           }
       } catch (err) {
           console.error("Error loading admin reports:", err);
           const container = document.getElementById('dailyTransactionsReport');
           if (container) {
               container.innerHTML = `<p class="p-2 text-red-400 text-sm">${escapeHtml(err.message || 'Unable to load reports.')}</p>`;
           }
       }
   }

   async function loadAdminData() {
       try {
           const data = await CyberCafeApi.request('get_admin_data');
           if (data.status !== 'success') return;
           renderTable('adminAttendantsList', ['Name', 'Username', 'Phone', 'Shift', 'Status', 'Action'],
               data.attendants.map(attendant => [
                   attendant.full_name, attendant.username, attendant.phone_number || '—', attendant.shift,
                   attendant.status,
                   htmlCell(`<button type="button" onclick="setAttendantStatus(${Number(attendant.attendant_id)}, '${attendant.status === 'Active' ? 'Inactive' : 'Active'}')"
                       class="text-indigo-300 hover:text-white">${attendant.status === 'Active' ? 'Deactivate' : 'Activate'}</button>`)
               ]));

           const terminals = document.getElementById('adminTerminalsGrid');
           if (terminals) {
               terminals.innerHTML = data.terminals.map(terminal => {
                   const inUse = terminal.terminal_status === 'In-Use';
                   const terminalId = Number(terminal.terminal_id);
                   const statusOptions = ['Available', 'Out-of-Service'].map(status =>
                       `<option value="${status}" ${terminal.terminal_status === status ? 'selected' : ''}>${status}</option>`
                   ).join('');
                   return `<form onsubmit="updateComputer(event, ${terminalId})" class="bg-slate-900 border border-slate-700 p-4 rounded-xl grid grid-cols-1 md:grid-cols-4 gap-3 items-center">
                       <div><strong>${escapeHtml(terminal.terminal_name)}</strong><p class="text-xs text-slate-400">${escapeHtml(terminal.ip_address || 'No IP address')}</p></div>
                       <select name="status" class="rounded-lg px-3 py-2 text-sm" ${inUse ? 'disabled' : ''}>${statusOptions}</select>
                       <input name="hourly_rate" type="number" min="0.01" step="0.01" value="${Number(terminal.hourly_rate)}" required class="rounded-lg px-3 py-2 text-sm" ${inUse ? 'disabled' : ''}>
                       <button class="bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg px-3 py-2 text-sm" ${inUse ? 'disabled' : ''}>Save · Ksh/hour</button>
                       ${inUse ? '<p class="md:col-span-4 text-xs text-amber-300">End the active session before changing status or rate.</p>' : ''}
                   </form>`;
               }).join('') || '<p class="text-slate-400 text-sm">No computers have been registered.</p>';
           }

           serviceCache = data.services;
           renderAdminServices();
       } catch (err) {
           console.error('Error loading administrator data:', err);
           alert(err.message || 'Unable to load administrator management data.');
       }
   }

   function renderAdminServices() {
       renderTable('adminServicesGrid', ['Service', 'Unit', 'Price per unit', 'Status', 'Action'],
           serviceCache.map(service => [
               service.service_name, service.unit_name, `Ksh ${formatAmount(service.unit_price)}`,
               service.status,
               htmlCell(`<button type="button" onclick="editService(${Number(service.service_id)})" class="text-indigo-300 hover:text-white">Edit</button>`)
           ]));
   }

   function editService(serviceId) {
       const service = serviceCache.find(item => Number(item.service_id) === serviceId);
       if (!service) return;
       document.getElementById('serviceId').value = service.service_id;
       document.getElementById('serviceName').value = service.service_name;
       document.getElementById('serviceUnit').value = service.unit_name;
       document.getElementById('servicePrice').value = service.unit_price;
       document.getElementById('serviceStatus').value = service.status;
       document.getElementById('serviceSaveButton').textContent = 'Save Changes';
   }

   async function saveService(event) {
       event.preventDefault();
       const payload = {
           service_id: Number(document.getElementById('serviceId').value) || 0,
           service_name: document.getElementById('serviceName').value.trim(),
           unit_name: document.getElementById('serviceUnit').value.trim(),
           unit_price: Number(document.getElementById('servicePrice').value),
           status: document.getElementById('serviceStatus').value
       };
       try {
           const result = await CyberCafeApi.request('save_service', payload);
           alert(result.message);
           if (result.status === 'success') {
               document.getElementById('serviceForm').reset();
               document.getElementById('serviceId').value = '';
               document.getElementById('serviceSaveButton').textContent = 'Add Service';
               loadAdminData();
           }
       } catch (err) {
           alert(err.message || 'Unable to save service.');
       }
   }

   async function createComputer(event) {
       event.preventDefault();
       try {
           const result = await CyberCafeApi.request('create_terminal', {
               terminal_name: document.getElementById('computerName').value.trim(),
               ip_address: document.getElementById('computerIp').value.trim(),
               hourly_rate: Number(document.getElementById('computerRate').value)
           });
           alert(result.message);
           if (result.status === 'success') {
               document.getElementById('computerForm').reset();
               loadAdminData();
           }
       } catch (err) {
           alert(err.message || 'Unable to add computer.');
       }
   }

   async function updateComputer(event, terminalId) {
       event.preventDefault();
       const form = event.currentTarget;
       try {
           const result = await CyberCafeApi.request('update_terminal', {
               terminal_id: terminalId,
               status: form.elements.status.value,
               hourly_rate: Number(form.elements.hourly_rate.value)
           });
           alert(result.message);
           if (result.status === 'success') loadAdminData();
       } catch (err) {
           alert(err.message || 'Unable to update computer.');
       }
   }

   async function setAttendantStatus(attendantId, status) {
       try {
           const result = await CyberCafeApi.request('set_attendant_status', { attendant_id: attendantId, status });
           alert(result.message);
           if (result.status === 'success') loadAdminData();
       } catch (err) {
           alert(err.message || 'Unable to update account.');
       }
   }

   function htmlCell(value) {
       return { html: value };
   }

   function renderTable(containerId, headers, rows) {
       const container = document.getElementById(containerId);
       if (!container) return;
       const content = rows.length
           ? `<table class="w-full text-sm text-left"><thead><tr>${headers.map(header => `<th class="p-2 text-slate-400">${escapeHtml(header)}</th>`).join('')}</tr></thead>
               <tbody>${rows.map(row => `<tr class="border-t border-slate-700">${row.map(value =>
                   `<td class="p-2">${value && typeof value === 'object' && Object.prototype.hasOwnProperty.call(value, 'html') ? value.html : escapeHtml(value ?? '')}</td>`
               ).join('')}</tr>`).join('')}</tbody></table>`
           : '<p class="p-2 text-slate-400 text-sm">No records found.</p>';
       container.innerHTML = content;
   }
   
   // Admin: Register Attendant
   async function registerAttendant(event) {
       event.preventDefault();
       const payload = {
           admin_id: currentUser.id,
           full_name: document.getElementById('attFullName').value,
           username: document.getElementById('attUsername').value,
           password: document.getElementById('attPassword').value,
           phone_number: document.getElementById('attPhone').value,
           shift: document.getElementById('attShift').value
       };
   
       try {
           const data = await CyberCafeApi.request('register_attendant', payload);
           alert(data.message);
           if (data.status === 'success') {
               document.getElementById('attendantRegForm').reset();
               loadAdminData();
           }
       } catch (err) {
           console.error("Error registering attendant:", err);
           alert(err.message || "Unable to register attendant. Please try again.");
       }
   }
   
   // Attendant: Register Customer
   async function registerCustomer(event) {
       event.preventDefault();
       const payload = {
           full_name: document.getElementById('custFullName').value,
           username: document.getElementById('custUsername').value,
           phone_number: document.getElementById('custPhone').value,
           pin: document.getElementById('custPin').value,
           initial_deposit: parseFloat(document.getElementById('custDeposit').value) || 0
       };
   
       try {
           const data = await CyberCafeApi.request('register_customer', payload);
           alert(data.message);
           if (data.status === 'success') {
               document.getElementById('customerRegForm').reset();
               loadCustomersList();
           }
       } catch (err) {
           console.error("Error registering customer:", err);
           alert(err.message);
       }
   }

   // Attendant: Add funds to a customer's wallet and record the payment.
   async function topUpCustomer(event) {
       event.preventDefault();
       const payload = {
           customer_id: parseInt(document.getElementById('topUpCustomerId').value, 10),
           amount: parseFloat(document.getElementById('topUpAmount').value),
           payment_method: document.getElementById('topUpPaymentMethod').value
       };

       try {
           const data = await CyberCafeApi.request('top_up_customer', payload);
           alert(data.message + (data.wallet_balance !== undefined
               ? ` New balance: Ksh ${Number(data.wallet_balance).toLocaleString()}`
               : ''));
           if (data.status === 'success') {
               const customerSelect = document.getElementById('topUpCustomerId');
               const customerName = customerSelect && customerSelect.selectedOptions.length
                   ? customerSelect.selectedOptions[0].textContent
                   : 'Customer';
               openReceipt({
                   type: 'WALLET TOP-UP',
                   customer: customerName,
                   description: 'Account credit',
                   amount: payload.amount,
                   paymentMethod: payload.payment_method,
                   balance: data.wallet_balance
               });
               document.getElementById('walletTopUpForm').reset();
               loadCustomersList();
           }
       } catch (err) {
           console.error("Error topping up customer wallet:", err);
           alert(err.message);
       }
   }
   
   // Attendant: Load Terminals Status
   async function loadTerminals() {
       try {
           const data = await CyberCafeApi.request('get_terminals');
           const grid = document.getElementById('terminalsGrid');
           if (!grid) return;

           grid.innerHTML = '';
           const terminalSelect = document.getElementById('sessionTerminalId');
           if (terminalSelect) {
               terminalSelect.innerHTML = '<option value="">Select available PC</option>';
           }

           if (data.status === 'success') {
               data.terminals.forEach(term => {
                   const isUse = term.terminal_status === 'In-Use';
                   const isAvailable = term.terminal_status === 'Available';
                   if (terminalSelect && term.terminal_status === 'Available') {
                       const option = document.createElement('option');
                       option.value = term.terminal_id;
                       option.textContent = `${term.terminal_name} - Ksh ${term.hourly_rate}/hour`;
                       terminalSelect.appendChild(option);
                   }
                   const statusClass = isUse ? 'bg-amber-500/20 text-amber-400'
                       : isAvailable ? 'bg-emerald-500/20 text-emerald-400'
                           : 'bg-red-500/20 text-red-400';
                   grid.innerHTML += `
                       <div class="bg-slate-900 border border-slate-700 p-4 rounded-xl space-y-3">
                           <div class="flex justify-between items-center">
                               <h4 class="font-bold text-white">${escapeHtml(term.terminal_name)}</h4>
                               <span class="text-xs px-2 py-0.5 rounded font-semibold ${statusClass}">${escapeHtml(term.terminal_status)}</span>
                           </div>
                           <p class="text-xs text-slate-400">${isUse ? 'Active User: ' + escapeHtml(term.customer_name || '') : `Rate: Ksh ${formatAmount(term.hourly_rate)}/hour`}</p>
                           ${isUse ? `<button onclick="terminateSession(${term.session_id}, ${term.terminal_id})" class="w-full bg-red-600/20 hover:bg-red-600 text-red-400 hover:text-white text-xs font-semibold py-1.5 rounded-lg transition">Terminate Session</button>` : ''}
                       </div>
                   `;
               });
           }
       } catch (err) {
           console.error("Error loading terminals:", err);
       }
   }
   
   // Attendant: Load Customers List
   async function loadCustomersList() {
       try {
           const data = await CyberCafeApi.request('get_customers');
           const select = document.getElementById('sessionCustomerId');
           if (select && data.status === 'success') {
               customerCache = data.customers;
               select.innerHTML = '<option value="">Select Registered Customer</option>';
               const topUpSelect = document.getElementById('topUpCustomerId');
               const serviceCustomerSelect = document.getElementById('serviceSaleCustomer');
               if (topUpSelect) {
                   topUpSelect.innerHTML = '<option value="">Select customer</option>';
               }
               if (serviceCustomerSelect) {
                   serviceCustomerSelect.innerHTML = '<option value="">Walk-in customer</option>';
               }
               data.customers.forEach(c => {
                   const label = `${c.full_name} (@${c.username}) - Bal: Ksh ${c.wallet_balance}`;
                   if (c.status !== 'Active') return;
                   const option = document.createElement('option');
                   option.value = c.customer_id;
                   option.textContent = label;
                   select.appendChild(option);
                   if (topUpSelect) {
                       const topUpOption = document.createElement('option');
                       topUpOption.value = c.customer_id;
                       topUpOption.textContent = label;
                       topUpSelect.appendChild(topUpOption);
                   }
                   if (serviceCustomerSelect) {
                       serviceCustomerSelect.appendChild(new Option(label, c.customer_id));
                   }
               });
               renderTable('customerManagementTable', ['Customer', 'Username', 'Phone', 'Balance', 'Status', 'Actions'],
                   data.customers.map(customer => [
                       customer.full_name, customer.username, customer.phone_number || '—',
                       `Ksh ${formatAmount(customer.wallet_balance)}`, customer.status,
                       htmlCell(`<button type="button" onclick="showCustomerHistory(${Number(customer.customer_id)})"
                           class="text-indigo-300 hover:text-white mr-3">History</button>
                           <button type="button" onclick="editCustomer(${Number(customer.customer_id)})"
                           class="text-indigo-300 hover:text-white mr-3">Edit</button>
                           <button type="button" onclick="setCustomerStatus(${Number(customer.customer_id)}, '${customer.status === 'Active' ? 'Inactive' : 'Active'}')"
                           class="text-amber-300 hover:text-white">${customer.status === 'Active' ? 'Deactivate' : 'Activate'}</button>`)
                   ]));
           }
       } catch (err) {
           console.error("Error loading customers:", err);
       }
   }

   async function loadServices() {
       try {
           const data = await CyberCafeApi.request('get_services');
           serviceCache = data.status === 'success' ? data.services : [];
           const select = document.getElementById('serviceSaleService');
           if (select) {
               select.innerHTML = '<option value="">Select service</option>';
               serviceCache.forEach(service => {
                   const option = new Option(
                       `${service.service_name} — Ksh ${formatAmount(service.unit_price)}/${service.unit_name}`,
                       service.service_id
                   );
                   option.disabled = Number(service.unit_price) <= 0;
                   select.appendChild(option);
               });
           }
       } catch (err) {
           console.error('Error loading service prices:', err);
           alert(err.message || 'Unable to load service prices.');
       }
   }

   async function recordServiceSale(event) {
       event.preventDefault();
       const payload = {
           service_id: Number(document.getElementById('serviceSaleService').value),
           customer_id: Number(document.getElementById('serviceSaleCustomer').value) || 0,
           quantity: Number(document.getElementById('serviceSaleQuantity').value),
           payment_method: document.getElementById('serviceSalePayment').value,
           reference_code: document.getElementById('serviceSaleReference').value.trim()
       };
       try {
           const result = await CyberCafeApi.request('record_service_sale', payload);
           alert(result.message + (result.total_amount ? ` Total: Ksh ${formatAmount(result.total_amount)}` : ''));
           if (result.status === 'success') {
               document.getElementById('serviceSaleForm').reset();
           }
       } catch (err) {
           alert(err.message || 'Unable to record service payment.');
       }
   }

   async function setCustomerStatus(customerId, status) {
       try {
           const result = await CyberCafeApi.request('set_customer_status', { customer_id: customerId, status });
           alert(result.message);
           if (result.status === 'success') loadCustomersList();
       } catch (err) {
           alert(err.message || 'Unable to update customer account.');
       }
   }

   function editCustomer(customerId) {
       const customer = customerCache.find(item => Number(item.customer_id) === customerId);
       if (!customer) return;
       document.getElementById('editCustomerId').value = customer.customer_id;
       document.getElementById('editCustomerName').value = customer.full_name;
       document.getElementById('editCustomerPhone').value = customer.phone_number || '';
       const modal = document.getElementById('customerEditModal');
       modal.classList.remove('hidden');
       modal.classList.add('flex');
   }

   async function saveCustomerDetails(event) {
       event.preventDefault();
       try {
           const result = await CyberCafeApi.request('update_customer', {
               customer_id: Number(document.getElementById('editCustomerId').value),
               full_name: document.getElementById('editCustomerName').value.trim(),
               phone_number: document.getElementById('editCustomerPhone').value.trim()
           });
           alert(result.message);
           if (result.status === 'success') {
               closeCustomerEdit();
               loadCustomersList();
           }
       } catch (err) {
           alert(err.message || 'Unable to save customer details.');
       }
   }

   function closeCustomerEdit() {
       const modal = document.getElementById('customerEditModal');
       modal.classList.add('hidden');
       modal.classList.remove('flex');
   }

   async function showCustomerHistory(customerId) {
       try {
           const result = await CyberCafeApi.request('get_customer_history', undefined, { customer_id: customerId });
           const customer = customerCache.find(item => Number(item.customer_id) === customerId);
           document.getElementById('customerHistoryTitle').textContent =
               `${customer ? customer.full_name : 'Customer'} — Transaction History`;
           renderTable('customerHistoryRows', ['Date', 'Description', 'Amount', 'Payment'],
               result.history.map(row => [
                   formatDateTime(row.created_at), row.description, `Ksh ${formatAmount(row.amount)}`, row.payment_method
               ]));
           const modal = document.getElementById('customerHistoryModal');
           modal.classList.remove('hidden');
           modal.classList.add('flex');
       } catch (err) {
           alert(err.message || 'Unable to load transaction history.');
       }
   }

   function closeCustomerHistory() {
       const modal = document.getElementById('customerHistoryModal');
       modal.classList.add('hidden');
       modal.classList.remove('flex');
   }
   
   // Attendant: Start PC Session
   async function startPcSession(event) {
       event.preventDefault();
       const payload = {
           terminal_id: parseInt(document.getElementById('sessionTerminalId').value),
           customer_id: parseInt(document.getElementById('sessionCustomerId').value),
           attendant_id: currentUser.id,
           allocated_minutes: parseInt(document.getElementById('sessionMinutes').value)
       };
   
       try {
           const data = await CyberCafeApi.request('start_session', payload);
           alert(data.message);
           if (data.status === 'success') {
               document.getElementById('startSessionForm').reset();
               loadTerminals();
           }
       } catch (err) {
           console.error("Error starting session:", err);
       }
   }
   
   // Attendant: Terminate Session
   async function terminateSession(sessionId, terminalId) {
       if (!confirm("Are you sure you want to forcefully end this session?")) return;
   
       try {
           const data = await CyberCafeApi.request('terminate_session', {
               session_id: sessionId,
               terminal_id: terminalId
           });
           alert(data.message);
           if (data.status === 'success') {
               loadTerminals();
           }
       } catch (err) {
           console.error("Error terminating session:", err);
           alert(err.message);
       }
   }

   // Attendant: Review submitted print jobs and update their processing status.
   async function loadPrintOrders() {
       const grid = document.getElementById('printOrdersGrid');
       if (!grid) return;

       try {
           const data = await CyberCafeApi.request('get_print_orders');
           grid.replaceChildren();
           const orders = Array.isArray(data.orders) ? data.orders : [];
           if (orders.length === 0) {
               grid.innerHTML = '<p class="text-slate-400 text-sm">There are no print orders in the queue.</p>';
               return;
           }

           orders.forEach(order => {
               const card = document.createElement('div');
               card.className = 'bg-slate-900 border border-slate-700 p-4 rounded-xl space-y-3';
               const customer = escapeHtml(order.customer_name || order.customer_username || 'Customer');
               const documentName = escapeHtml(order.document_name);
               const statusColor = order.order_status === 'Pending'
                   ? 'text-amber-400'
                   : order.order_status === 'Printing'
                       ? 'text-indigo-400'
                       : order.order_status === 'Completed'
                           ? 'text-emerald-400'
                           : 'text-red-400';
               let actions = '';
               if (order.order_status === 'Pending') {
                   actions = `<button type="button" onclick="updatePrintOrder(${Number(order.print_id)}, 'Printing')" class="bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold px-3 py-2 rounded-lg">Start printing</button>
                       <button type="button" onclick="updatePrintOrder(${Number(order.print_id)}, 'Cancelled')" class="bg-red-600/20 hover:bg-red-600 text-red-300 text-xs font-semibold px-3 py-2 rounded-lg">Cancel</button>`;
               } else if (order.order_status === 'Printing') {
                   actions = `<button type="button" onclick="updatePrintOrder(${Number(order.print_id)}, 'Completed')" class="bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold px-3 py-2 rounded-lg">Mark completed</button>
                       <button type="button" onclick="updatePrintOrder(${Number(order.print_id)}, 'Cancelled')" class="bg-red-600/20 hover:bg-red-600 text-red-300 text-xs font-semibold px-3 py-2 rounded-lg">Cancel</button>`;
               }
               card.innerHTML = `
                   <div class="flex justify-between gap-3">
                       <div>
                           <h4 class="font-bold text-white">${documentName}</h4>
                           <p class="text-xs text-slate-400">${customer} · ${escapeHtml(order.terminal_name || '')}</p>
                       </div>
                       <span class="text-xs font-semibold ${statusColor}">${escapeHtml(order.order_status)}</span>
                   </div>
                   <p class="text-sm text-slate-300">${Number(order.page_count)} page(s) · ${Number(order.copies)} copy/copies · ${escapeHtml(order.color_type)}</p>
                   <p class="text-sm text-emerald-400">Ksh ${Number(order.total_cost).toLocaleString()}</p>
                   ${actions ? `<div class="flex gap-2">${actions}</div>` : ''}
               `;
               grid.appendChild(card);
           });
       } catch (err) {
           console.error("Error loading print orders:", err);
           grid.innerHTML = `<p class="text-red-400 text-sm">${escapeHtml(err.message)}</p>`;
       }
   }

   async function updatePrintOrder(printId, orderStatus) {
       try {
           const data = await CyberCafeApi.request('update_print_order', {
               print_id: printId,
               order_status: orderStatus
           });
           alert(data.message);
           if (data.status === 'success') {
               loadPrintOrders();
           }
       } catch (err) {
           console.error("Error updating print order:", err);
           alert(err.message);
       }
   }
   
   // Customer: Load Dashboard Data
   function loadCustomerDashboard() {
       if (currentUser) {
           setElementText('custWelcomeName', `Welcome, ${currentUser.full_name}`);
           setElementText('custWalletDisplay', `Ksh ${parseFloat(currentUser.wallet_balance || 0).toLocaleString()}`);
       }
   }
   
   // Customer: Submit Print Order
   async function submitPrintOrder(event) {
       event.preventDefault();
       const payload = {
           customer_id: currentUser.id,
           terminal_id: 1, // Default terminal assignment for customer portal simulation
           document_name: document.getElementById('printDocName').value,
           page_count: parseInt(document.getElementById('printPages').value),
           copies: parseInt(document.getElementById('printCopies').value),
           color_type: document.getElementById('printColor').value
       };
   
       try {
           const data = await CyberCafeApi.request('print_order', payload);
           alert(data.message + (data.total_cost ? ` (Total Cost: Ksh ${data.total_cost})` : ''));
           if (data.status === 'success') {
               document.getElementById('printOrderForm').reset();
           }
       } catch (err) {
           console.error("Error submitting print order:", err);
           alert(err.message);
       }
   }

   function openReceipt(receipt) {
       if (!receipt.number) {
           receipt.number = `REC-${Date.now().toString().slice(-8)}`;
           receipt.createdAt = new Date().toLocaleString();
       }

       let modal = document.getElementById('receiptModal');
       if (!modal) {
           modal = document.createElement('div');
           modal.id = 'receiptModal';
           modal.className = 'hidden fixed inset-0 z-50 bg-black/70 items-center justify-center p-4';
           modal.innerHTML = `
               <div class="w-full max-w-md bg-white text-slate-900 rounded-xl p-6 shadow-2xl">
                   <div id="receiptPrintable" class="receipt-printable"></div>
                   <div class="no-print flex gap-2 mt-5">
                       <button type="button" onclick="printCurrentReceipt()" class="flex-1 bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-3 rounded-lg">
                           <i class="fas fa-print mr-2"></i>Print Receipt
                       </button>
                       <button type="button" onclick="closeReceiptModal()" class="flex-1 border border-slate-300 text-slate-700 font-bold py-3 rounded-lg">Close</button>
                   </div>
               </div>
           `;
           document.body.appendChild(modal);
       }

       document.getElementById('receiptPrintable').innerHTML = `
           <div class="text-center border-b border-dashed border-slate-400 pb-3 mb-4">
               <h2 class="text-xl font-black">PrimeTech Cyber Cafe</h2>
               <p class="text-xs text-slate-600">Payment Receipt</p>
           </div>
           <div class="space-y-2 text-sm">
               <div class="flex justify-between"><span>Receipt</span><strong>${escapeHtml(receipt.number)}</strong></div>
               <div class="flex justify-between"><span>Date</span><strong>${escapeHtml(receipt.createdAt || new Date().toLocaleString())}</strong></div>
               <div class="flex justify-between"><span>Customer</span><strong>${escapeHtml(receipt.customer)}</strong></div>
               <div class="flex justify-between"><span>Service</span><strong>${escapeHtml(receipt.type)}</strong></div>
               <div class="border-t border-dashed border-slate-400 pt-2 mt-2">
                   <p>${escapeHtml(receipt.description || '')}</p>
               </div>
               ${receipt.reference ? `<p><strong>Reference:</strong> ${escapeHtml(receipt.reference)}</p>` : ''}
               ${receipt.notes ? `<p><strong>Notes:</strong> ${escapeHtml(receipt.notes)}</p>` : ''}
               ${receipt.balance !== undefined ? `<p><strong>Wallet balance:</strong> Ksh ${Number(receipt.balance).toLocaleString()}</p>` : ''}
               <div class="flex justify-between border-t-2 border-slate-800 pt-3 mt-3 text-lg">
                   <strong>AMOUNT PAID</strong>
                   <strong>Ksh ${Number(receipt.amount).toLocaleString()}</strong>
               </div>
               <p class="text-right text-xs"><strong>Payment:</strong> ${escapeHtml(receipt.paymentMethod)}</p>
           </div>
           <p class="text-center text-xs text-slate-500 mt-5">Thank you for your business</p>
       `;
       modal.classList.remove('hidden');
       modal.classList.add('flex');
   }

   function closeReceiptModal() {
       const modal = document.getElementById('receiptModal');
       if (!modal) return;
       modal.classList.add('hidden');
       modal.classList.remove('flex');
   }

   function printCurrentReceipt() {
       const modal = document.getElementById('receiptModal');
       if (!modal) return;
       const printable = document.getElementById('receiptPrintable');
       if (!printable) return;
       let printStyle = document.getElementById('receiptPrintStyle');
       if (!printStyle) {
           printStyle = document.createElement('style');
           printStyle.id = 'receiptPrintStyle';
           printStyle.textContent = `
               @media print {
                   body * { visibility: hidden !important; }
                   #receiptModal, #receiptModal * { visibility: visible !important; }
                   #receiptModal { position: absolute !important; inset: 0 !important; display: block !important; background: white !important; padding: 0 !important; }
                   #receiptModal > div { max-width: 80mm !important; margin: 0 auto !important; box-shadow: none !important; border-radius: 0 !important; }
                   .no-print { display: none !important; }
               }
           `;
           document.head.appendChild(printStyle);
       }
       window.print();
   }
   
   // Helper utility
   function setElementText(id, text) {
       const el = document.getElementById(id);
       if (el) el.innerText = text;
   }

   function escapeHtml(value) {
       return String(value).replace(/[&<>"']/g, character => ({
           '&': '&amp;',
           '<': '&lt;',
           '>': '&gt;',
           '"': '&quot;',
           "'": '&#39;'
       }[character]));
   }

   function formatAmount(value) {
       return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
   }

   function formatDateTime(value) {
       if (!value) return '';
       const date = new Date(String(value).replace(' ', 'T'));
       return Number.isNaN(date.getTime()) ? String(value) : date.toLocaleString();
   }