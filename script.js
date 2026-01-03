/*******************************************************************
 * Smart Chrism Shop - Frontend Logic
 * --------------------------------
 * Handles:
 *  - Product display
 *  - Cart system
 *  - Admin dashboard
 *  - Checkout and M-Pesa payment integration
 *  - Backend integrations for:
 *      -> Products CRUD
 *      -> M-Pesa payments
 *      -> Order management
 *******************************************************************/

// ------------------ Helpers: Products from Database ------------------
let cachedProducts = null;
let productsLoadTime = 0;

async function loadProducts(forceRefresh = false) {
  const now = Date.now();
  const PRODUCTS_CACHE_DURATION = 30000; // 30 second cache (reduced for faster updates)
  
  // Return cached products if still valid and not forcing refresh
  if (!forceRefresh && cachedProducts && (now - productsLoadTime) < PRODUCTS_CACHE_DURATION) {
    return cachedProducts;
  }
  
  // Try to fetch from API with cache-busting parameter
  try {
    const cacheBuster = forceRefresh ? '?t=' + now : '';
    const response = await fetch('api_products.php' + cacheBuster, {
      credentials: 'include',
      cache: forceRefresh ? 'no-cache' : 'default'
    });

    if (response.ok) {
      const data = await response.json();
      if (data.ok && Array.isArray(data.products)) {
        // Clear any old localStorage data to prevent conflicts
        if (localStorage.getItem('products')) {
          localStorage.removeItem('products');
          console.log('Cleared old localStorage products - using database products only');
        }
        cachedProducts = data.products;
        productsLoadTime = now;
        console.log(`✓ Loaded ${data.products.length} product(s) from database`);
        return cachedProducts;
      } else {
        console.warn('API returned invalid data structure:', data);
        // If API says ok but no products array, return empty array
        if (data.ok) {
          console.log('API returned ok but no products array - returning empty array');
          return [];
        }
      }
    } else {
      const errorText = await response.text().catch(() => '');
      console.error('API request failed:', response.status, response.statusText);
      if (errorText) {
        console.error('Error details:', errorText.substring(0, 200));
      }
    }
  } catch (error) {
    console.error('Failed to load products from API:', error);
    console.error('Error details:', error.message);
  }
  
  // Don't fallback to localStorage - it might have old/stale data
  // Return empty array and let user know to refresh or check admin panel
  console.warn('⚠️ Could not load products from API. Please refresh the page or check if products exist in admin panel.');
  return [];
}

// Note: saveProducts() removed - products are now stored in database only
// Cache is managed automatically by loadProducts()
function loadCart() {
  try {
    const raw = localStorage.getItem('cart');
    if (!raw) return [];
    const cart = JSON.parse(raw);
    // Validate cart is an array
    if (!Array.isArray(cart)) {
      console.warn('Invalid cart data in localStorage, resetting...');
      localStorage.removeItem('cart');
      return [];
    }
    // Clean up cart items - ensure they have required fields
    return cart.filter(item => item && item.id && item.price !== undefined).map(item => ({
      id: item.id,
      title: item.title || item.name || 'Product',
      price: parseFloat(item.price) || 0,
      qty: parseInt(item.qty) || 1
    }));
  } catch (error) {
    console.error('Error loading cart:', error);
    localStorage.removeItem('cart');
    return [];
  }
}

function saveCart(c) {
  try {
    // Validate cart before saving
    if (!Array.isArray(c)) {
      console.error('Invalid cart data, not saving');
      return;
    }
    localStorage.setItem('cart', JSON.stringify(c));
    updateCartUI();
  } catch (error) {
    console.error('Error saving cart:', error);
    toast('Error saving cart. Please try again.');
  }
}

// ------------------ Render products ------------------
async function renderProducts(forceRefresh = false) {
  const grid = document.getElementById('productGrid');
  if (!grid) return;
  
  // Show loading state
  grid.innerHTML = '<div style="text-align:center;padding:40px;color:var(--muted)">Loading products...</div>';
  
  try {
    const products = await loadProducts(forceRefresh);
    grid.innerHTML = '';
    
    if (products.length === 0) {
      grid.innerHTML = '<div style="text-align:center;padding:40px;color:var(--muted)">No products available. Check back later!</div>';
      return;
    }
    
    products.forEach(p => {
      const el = document.createElement('div');
      el.className = 'card';
      const editButton = adminLoggedIn
        ? `<button class="btn ghost" data-edit="${p.id}">Edit</button>`
        : '';
      
      // Handle image path
      let imageSrc = p.image || '';
      if (imageSrc && !imageSrc.startsWith('http://') && !imageSrc.startsWith('https://')) {
        imageSrc = imageSrc.startsWith('./') ? imageSrc : './' + imageSrc;
      }
      
      el.innerHTML = `
        <div class="thumb">
          ${imageSrc ? `<img src="${imageSrc}" alt="${p.title || p.name || 'Product'}" style="width:100%;height:100%;object-fit:cover;border-radius:8px" onerror="this.style.display='none';this.parentElement.innerHTML='${(p.title || p.name || 'Product').substring(0, 20)}'">` : (p.title || p.name || 'Product')}
        </div>
        <div>
          <div style="display:flex;justify-content:space-between;align-items:center">
            <div style="font-weight:700">${p.title || p.name || 'Product'}</div>
            <div class="price">KSH ${(+p.price).toFixed(2)}</div>
          </div>
          <div class="muted" style="font-size:13px;margin-top:6px">${p.description || ''}</div>
        </div>
        <div style="display:flex;gap:8px;margin-top:8px">
          <button class="btn" data-add="${p.id}">Add to cart</button>
          ${editButton}
        </div>
      `;
      grid.appendChild(el);
    });
    
    // Re-attach event listeners
    attachProductEventListeners();
  } catch (error) {
    console.error('Error rendering products:', error);
    grid.innerHTML = '<div style="text-align:center;padding:40px;color:var(--danger)">Error loading products. Please refresh the page.</div>';
  }
}

function attachProductEventListeners() {
  // Don't attach duplicate listeners - the global click handler already handles [data-add] and [data-edit]
  // This function is kept for compatibility but doesn't need to do anything
  // The global document click handler will catch all clicks on [data-add] and [data-edit] buttons
}

// ------------------ Cart logic ------------------
let cartUpdateTimeout = null;
function updateCartUI() {
  // Debounce cart updates to prevent double updates
  if (cartUpdateTimeout) {
    clearTimeout(cartUpdateTimeout);
  }
  
  cartUpdateTimeout = setTimeout(() => {
    _updateCartUI();
    cartUpdateTimeout = null;
  }, 10); // Small delay to batch rapid updates
}

function _updateCartUI() {
  try {
    const list = loadCart();
    const cartList = document.getElementById('cartList');
    const cartTotal = document.getElementById('cartTotal');
    const cartCount = document.getElementById('cartCount');
    
    // Check if required DOM elements exist
    if (!cartList) {
      console.warn('Cart list element not found');
      return;
    }
    
    cartList.innerHTML = '';
    let total = 0;
    
    list.forEach(item => {
      const price = parseFloat(item.price) || 0;
      const qty = parseInt(item.qty) || 0;
      const itemTotal = price * qty;
      total += itemTotal;
      
      const row = document.createElement('div');
      row.className = 'cart-item';
      row.innerHTML = `
        <div style="flex:1">
          ${escapeHtml(item.title || 'Product')}
          <div class="muted">${qty} × KSH ${price.toFixed(2)}</div>
        </div>
        <div>
          <button data-inc="${item.id}" class="btn ghost">+</button>
          <button data-dec="${item.id}" class="btn ghost">−</button>
        </div>
      `;
      cartList.appendChild(row);
    });
    
    const finalTotal = isNaN(total) ? 0 : total;
    
    // Update total and count if elements exist
    if (cartTotal) {
      cartTotal.textContent = `KSH ${finalTotal.toFixed(2)}`;
    }
    if (cartCount) {
      cartCount.textContent = list.reduce((s, i) => {
        const qty = parseInt(i.qty) || 0;
        return s + qty;
      }, 0);
    }
    
    // Show/hide "Place Order" button based on cart items
    const showCheckoutBtn = document.getElementById('showCheckoutBtn');
    if (showCheckoutBtn) {
      if (list.length > 0) {
        showCheckoutBtn.style.display = 'block';
      } else {
        showCheckoutBtn.style.display = 'none';
        // Also hide checkout form if cart is empty
        const checkoutSection = document.getElementById('checkoutSection');
        if (checkoutSection) {
          checkoutSection.style.display = 'none';
        }
      }
    }
  } catch (error) {
    console.error('Error updating cart UI:', error);
  }
}

// Helper function to escape HTML
function escapeHtml(text) {
  const div = document.createElement('div');
  div.textContent = text;
  return div.innerHTML;
}

async function addToCart(id) {
  try {
    // Normalize ID to number for consistent comparison
    const productId = typeof id === 'string' ? parseInt(id) || id : id;
    
    const products = await loadProducts();
    const p = products.find(x => {
      const xId = typeof x.id === 'string' ? parseInt(x.id) || x.id : x.id;
      return xId == productId || xId === productId;
    });
    
    if (!p) {
      console.error('Product not found:', productId, 'Available products:', products.map(p => p.id));
      toast('Product not found. Please refresh the page.');
      return;
    }
    
    let cart = loadCart();
    // Normalize IDs for comparison
    const existing = cart.find(c => {
      const cId = typeof c.id === 'string' ? parseInt(c.id) || c.id : c.id;
      return cId == productId || cId === productId;
    });
    
    if (existing) {
      existing.qty = (parseInt(existing.qty) || 0) + 1;
    } else {
      cart.push({ 
        id: p.id, 
        title: p.title || p.name || 'Product', 
        price: parseFloat(p.price) || 0, 
        qty: 1 
      });
    }
    
    saveCart(cart);
    toast('Added to cart');
  } catch (error) {
    console.error('Error adding to cart:', error);
    toast('Error adding to cart. Please try again.');
  }
}

let adminLoggedIn = false;
let adminEmail = '';

// ------------------ Admin editor ------------------
function openEditor(mode = 'edit', product) {
  const modal = document.getElementById('editorModal');
  modal.style.display = 'flex';
  document.getElementById('modalTitle').textContent =
    mode === 'new' ? 'Add product' : 'Edit product';
  const form = document.getElementById('productForm');
  form.reset();
  form.elements['image'].value = '';
  if (form.elements['imageFile']) {
    form.elements['imageFile'].value = '';
  }
  if (product) {
    form.elements['id'].value = product.id;
    form.elements['title'].value = product.title;
    form.elements['description'].value = product.description;
    form.elements['price'].value = product.price;
    form.elements['stock'].value = product.stock;
    form.elements['image'].value = product.image || '';
  }
}
function closeEditor() {
  document.getElementById('editorModal').style.display = 'none';
}

// ------------------ Toast message ------------------
function toast(msg, tm = 2000) {
  const t = document.getElementById('toast');
  t.textContent = msg;
  t.style.display = 'block';
  setTimeout(() => (t.style.display = 'none'), tm);
}

// ------------------ Payment Instructions ------------------
let currentOrderData = null;

function showPaymentInstructions(orderId, total, customerName, customerPhone, orderItems = [], shippingDetails = {}) {
  const modal = document.getElementById('paymentInstructionsModal');
  const paybill = '247247';
  const account = '0705399169';
  const numTotal = parseFloat(total) || 0;
  const amount = numTotal.toFixed(2);
  
  // Store order data for later use
  currentOrderData = {
    orderId,
    total: amount,
    customerName,
    customerPhone,
    paybill,
    account,
    items: orderItems,
    shipping: shippingDetails
  };
  
  // Update modal content
  document.getElementById('paymentOrderId').textContent = '#' + orderId;
  document.getElementById('trackOrderId').textContent = '#' + orderId;
  document.getElementById('paymentTotalAmount').textContent = 'KSh ' + amount;
  document.getElementById('paymentPaybill').textContent = paybill;
  document.getElementById('paymentAccount').textContent = account;
  document.getElementById('paymentAmount').textContent = 'KSh ' + amount;
  
  // Display order items
  const itemsContainer = document.getElementById('paymentOrderItems');
  if (orderItems && orderItems.length > 0) {
    let itemsHtml = '';
    orderItems.forEach(item => {
      const itemName = item.title || item.name || 'Product';
      const itemQty = item.qty || item.quantity || 1;
      const itemPrice = (item.price || 0).toFixed(2);
      const itemTotal = ((item.price || 0) * itemQty).toFixed(2);
      itemsHtml += `<div style="display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid #dee2e6">
        <span>${itemName} × ${itemQty}</span>
        <span style="font-weight:600">KSh ${itemTotal}</span>
      </div>`;
    });
    itemsHtml += `<div style="display:flex;justify-content:space-between;padding:8px 0;margin-top:8px;border-top:2px solid #25D366;font-weight:700;color:#25D366">
      <span>Total:</span>
      <span>KSh ${amount}</span>
    </div>`;
    itemsContainer.innerHTML = itemsHtml;
  } else {
    itemsContainer.innerHTML = `<div style="color:#6c757d">Total: KSh ${amount}</div>`;
  }
  
  // Create full payment message
  const paymentMessage = `📦 ORDER #${orderId}\n\n💰 PAYMENT DETAILS:\nPaybill: ${paybill}\nAccount: ${account}\nAmount: KSh ${amount}\n\n👤 CUSTOMER:\nName: ${customerName}\nPhone: ${customerPhone}\n\n✅ Please complete payment to confirm your order.`;
  document.getElementById('paymentFullMessage').textContent = paymentMessage;
  
  // Update WhatsApp link with better message
  const whatsappText = encodeURIComponent(`✅ Payment Confirmation\n\nOrder ID: #${orderId}\nAmount: KSh ${amount}\nCustomer: ${customerName}\nPhone: ${customerPhone}\n\nI have completed the M-Pesa payment. Please confirm my order.`);
  document.getElementById('whatsappLink').href = `https://wa.me/254705399169?text=${whatsappText}`;
  
  // Show modal
  modal.style.display = 'flex';
  
  // Save order locally
  saveOrderToLocalStorage(orderId, total, customerName, customerPhone, orderItems);
  
  // Automatically send order details to WhatsApp
  sendOrderToWhatsApp(orderId, amount, customerName, customerPhone, orderItems, paybill, account, shippingDetails);
}

function sendOrderToWhatsApp(orderId, total, customerName, customerPhone, orderItems, paybill, account, shippingDetails = {}) {
  // Format order items
  let itemsText = '';
  if (orderItems && orderItems.length > 0) {
    orderItems.forEach(item => {
      const itemName = item.title || item.name || 'Product';
      const itemQty = item.qty || item.quantity || 1;
      const itemPrice = (item.price || 0).toFixed(2);
      const itemTotal = ((item.price || 0) * itemQty).toFixed(2);
      itemsText += `\n• ${itemName} × ${itemQty} = KSh ${itemTotal}`;
    });
  }
  
  // Format shipping address
  let shippingText = '';
  if (shippingDetails.address) {
    shippingText = shippingDetails.address;
    if (shippingDetails.division) {
      shippingText += `, ${shippingDetails.division}`;
    }
    if (shippingDetails.county) {
      shippingText += `, ${shippingDetails.county}`;
    }
  }
  
  // Create WhatsApp message with order details
  const whatsappMessage = `🛒 *NEW ORDER RECEIVED*

📦 *Order ID:* #${orderId}
💰 *Total Amount:* KSh ${total}

👤 *Customer Details:*
• Name: ${customerName}
• Phone: ${customerPhone}
${shippingText ? `• Address: ${shippingText}` : ''}

📦 *Order Items:*
${itemsText || '• No items listed'}

💰 *Payment Details:*
• Paybill: ${paybill}
• Account: ${account}
• Amount: KSh ${total}

⏰ Order placed: ${new Date().toLocaleString('en-KE', { timeZone: 'Africa/Nairobi' })}

Please process this order. Thank you!`;

  // Encode message for WhatsApp URL
  const encodedMessage = encodeURIComponent(whatsappMessage);
  
  // Open WhatsApp with pre-filled message
  const whatsappUrl = `https://wa.me/254705399169?text=${encodedMessage}`;
  
  // Open in new window/tab
  window.open(whatsappUrl, '_blank');
}

function copyAllPaymentDetails() {
  if (!currentOrderData) return;
  
  const details = `Paybill: ${currentOrderData.paybill}\nAccount: ${currentOrderData.account}\nAmount: KSh ${currentOrderData.total}\nOrder: #${currentOrderData.orderId}`;
  
  navigator.clipboard.writeText(details).then(() => {
    toast('All payment details copied!');
  }).catch(() => {
    const textArea = document.createElement('textarea');
    textArea.value = details;
    document.body.appendChild(textArea);
    textArea.select();
    document.execCommand('copy');
    document.body.removeChild(textArea);
    toast('All payment details copied!');
  });
}

function printPaymentInstructions() {
  if (!currentOrderData) return;
  
  const printWindow = window.open('', '_blank');
  const printContent = `
    <!DOCTYPE html>
    <html>
    <head>
      <title>Payment Instructions - Order #${currentOrderData.orderId}</title>
      <style>
        body { font-family: Arial, sans-serif; padding: 20px; max-width: 600px; margin: 0 auto; }
        h1 { color: #25D366; }
        .payment-box { border: 2px solid #25D366; padding: 20px; margin: 20px 0; border-radius: 8px; }
        .detail { margin: 10px 0; font-size: 18px; }
        .amount { font-size: 24px; font-weight: bold; color: #856404; }
      </style>
    </head>
    <body>
      <h1>Payment Instructions</h1>
      <p><strong>Order #${currentOrderData.orderId}</strong></p>
      <div class="payment-box">
        <h2>M-Pesa Payment Details</h2>
        <div class="detail"><strong>Paybill:</strong> ${currentOrderData.paybill}</div>
        <div class="detail"><strong>Account:</strong> ${currentOrderData.account}</div>
        <div class="detail amount"><strong>Amount:</strong> KSh ${currentOrderData.total}</div>
      </div>
      <h3>Payment Steps:</h3>
      <ol>
        <li>Open M-Pesa on your phone</li>
        <li>Select "Pay Bill"</li>
        <li>Enter Paybill: ${currentOrderData.paybill}</li>
        <li>Enter Account: ${currentOrderData.account}</li>
        <li>Enter Amount: KSh ${currentOrderData.total}</li>
        <li>Enter your M-Pesa PIN and confirm</li>
      </ol>
      <p><strong>Customer:</strong> ${currentOrderData.customerName}</p>
      <p><strong>Phone:</strong> ${currentOrderData.customerPhone}</p>
      <p style="margin-top: 30px; font-size: 12px; color: #666;">Generated on ${new Date().toLocaleString()}</p>
    </body>
    </html>
  `;
  
  printWindow.document.write(printContent);
  printWindow.document.close();
  printWindow.print();
}

function saveOrderLocally() {
  if (!currentOrderData) return;
  saveOrderToLocalStorage(
    currentOrderData.orderId,
    currentOrderData.total,
    currentOrderData.customerName,
    currentOrderData.customerPhone,
    currentOrderData.items
  );
  toast('Order details saved locally! You can access them anytime.');
}

function saveOrderToLocalStorage(orderId, total, name, phone, items) {
  const orders = JSON.parse(localStorage.getItem('saved_orders') || '[]');
  const orderData = {
    id: orderId,
    total: total,
    name: name,
    phone: phone,
    items: items,
    date: new Date().toISOString(),
    status: 'pending'
  };
  
  // Remove duplicate if exists
  const filtered = orders.filter(o => o.id !== orderId);
  filtered.unshift(orderData); // Add to beginning
  
  // Keep only last 10 orders
  const limited = filtered.slice(0, 10);
  localStorage.setItem('saved_orders', JSON.stringify(limited));
}

function submitMpesaCode() {
  const codeInput = document.getElementById('mpesaCodeInput');
  const submitBtn = document.getElementById('submitMpesaCodeBtn');
  const messageEl = document.getElementById('mpesaCodeMessage');
  
  if (!currentOrderData || !currentOrderData.orderId) {
    messageEl.style.display = 'block';
    messageEl.style.color = '#dc3545';
    messageEl.textContent = 'Order data not found. Please refresh the page.';
    return;
  }
  
  const mpesaCode = codeInput.value.trim().toUpperCase();
  
  if (!mpesaCode) {
    messageEl.style.display = 'block';
    messageEl.style.color = '#dc3545';
    messageEl.textContent = 'Please enter your M-Pesa confirmation code.';
    return;
  }
  
  // Validate format (alphanumeric, at least 10 characters)
  if (!/^[A-Z0-9]{10,20}$/.test(mpesaCode)) {
    messageEl.style.display = 'block';
    messageEl.style.color = '#dc3545';
    messageEl.textContent = 'Invalid M-Pesa code format. Please check and try again.';
    return;
  }
  
  // Disable button and show loading
  submitBtn.disabled = true;
  submitBtn.textContent = 'Submitting...';
  messageEl.style.display = 'none';
  
  // Submit to backend
  fetch('submit_mpesa_code.php', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json'
    },
    body: JSON.stringify({
      order_id: currentOrderData.orderId,
      mpesa_code: mpesaCode
    })
  })
  .then(response => response.json())
  .then(data => {
    if (data.ok) {
      messageEl.style.display = 'block';
      messageEl.style.color = '#28a745';
      messageEl.textContent = '✓ ' + (data.message || 'M-Pesa code submitted successfully!');
      codeInput.value = '';
      codeInput.disabled = true;
      submitBtn.disabled = true;
      submitBtn.textContent = 'Submitted ✓';
    } else {
      messageEl.style.display = 'block';
      messageEl.style.color = '#dc3545';
      messageEl.textContent = '✗ ' + (data.error || 'Failed to submit code. Please try again.');
      submitBtn.disabled = false;
      submitBtn.textContent = 'Submit';
    }
  })
  .catch(error => {
    console.error('Error submitting M-Pesa code:', error);
    messageEl.style.display = 'block';
    messageEl.style.color = '#dc3545';
    messageEl.textContent = '✗ Network error. Please check your connection and try again.';
    submitBtn.disabled = false;
    submitBtn.textContent = 'Submit';
  });
}

function copyPaymentMessage() {
  const messageEl = document.getElementById('paymentFullMessage');
  const text = messageEl.textContent || messageEl.innerText || '';
  
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(text).then(() => {
      toast('Payment message copied to clipboard!');
    }).catch(() => {
      // Fallback for older browsers
      const textArea = document.createElement('textarea');
      textArea.value = text;
      textArea.style.position = 'fixed';
      textArea.style.opacity = '0';
      document.body.appendChild(textArea);
      textArea.select();
      document.execCommand('copy');
      document.body.removeChild(textArea);
      toast('Payment message copied to clipboard!');
    });
  } else {
    // Fallback for older browsers
    const textArea = document.createElement('textarea');
    textArea.value = text;
    textArea.style.position = 'fixed';
    textArea.style.opacity = '0';
    document.body.appendChild(textArea);
    textArea.select();
    document.execCommand('copy');
    document.body.removeChild(textArea);
    toast('Payment message copied to clipboard!');
  }
}

// Close payment modal
document.addEventListener('DOMContentLoaded', function() {
  const closeBtn = document.getElementById('closePaymentModal');
  if (closeBtn) {
    closeBtn.addEventListener('click', function() {
      document.getElementById('paymentInstructionsModal').style.display = 'none';
    });
  }
});

// Copy to clipboard helper with enhanced visual feedback
function copyToClipboard(element, label) {
  const text = element.textContent.trim();
  const originalBg = element.style.background || '#fff';
  const originalColor = element.style.color || '';
  const originalTransform = element.style.transform || '';
  const originalBoxShadow = element.style.boxShadow || '';
  
  navigator.clipboard.writeText(text).then(() => {
    // Enhanced visual feedback
    element.style.background = '#d4edda';
    element.style.color = '#155724';
    element.style.transform = 'scale(1.1)';
    element.style.boxShadow = '0 4px 12px rgba(40, 167, 69, 0.4)';
    element.style.transition = 'all 0.3s ease';
    
    // Show checkmark
    const checkmark = document.createElement('span');
    checkmark.textContent = ' ✓';
    checkmark.style.color = '#28a745';
    checkmark.style.fontWeight = 'bold';
    element.appendChild(checkmark);
    
    toast(`✓ ${label} copied: ${text}`, 2000);
    
    setTimeout(() => {
      element.style.background = originalBg;
      element.style.color = originalColor;
      element.style.transform = originalTransform;
      element.style.boxShadow = originalBoxShadow;
      if (checkmark.parentNode) {
        checkmark.parentNode.removeChild(checkmark);
      }
    }, 1500);
  }).catch(() => {
    // Fallback for older browsers
    const textArea = document.createElement('textarea');
    textArea.value = text;
    textArea.style.position = 'fixed';
    textArea.style.opacity = '0';
    document.body.appendChild(textArea);
    textArea.select();
    document.execCommand('copy');
    document.body.removeChild(textArea);
    
    // Visual feedback for fallback
    element.style.background = '#d4edda';
    element.style.color = '#155724';
    setTimeout(() => {
      element.style.background = originalBg;
      element.style.color = originalColor;
    }, 500);
    
    toast(`✓ ${label} copied: ${text}`, 2000);
  });
}

// ------------------ Backend placeholder calls ------------------
async function callBackendCreateProduct(product) {
  try {
    // Prepare data for API
    const productData = {
      name: product.title || product.name,
      title: product.title || product.name,
      price: product.price,
      category: product.category || '',
      description: product.description || '',
      image: product.image || ''
    };
    
    // Create FormData for file upload if image is a File object
    let body;
    let contentType = 'application/json';
    
    if (product.imageFile && product.imageFile instanceof File) {
      // Use FormData for file upload
      body = new FormData();
      body.append('name', productData.name);
      body.append('title', productData.title);
      body.append('price', productData.price);
      body.append('category', productData.category);
      body.append('description', productData.description);
      body.append('image', product.imageFile);
      contentType = null; // Let browser set Content-Type with boundary for FormData
    } else {
      // Use JSON for regular data
      body = JSON.stringify(productData);
    }
    
    const options = {
      method: 'POST',
      credentials: 'include',
      body: body
    };
    
    if (contentType) {
      options.headers = { 'Content-Type': contentType };
    }
    
    const response = await fetch('api_products.php', options);
    const data = await response.json();
    
    if (!response.ok || !data.ok) {
      throw new Error(data.error || 'Failed to create product');
    }
    
    return data.product || data;
  } catch (error) {
    console.error('Error creating product:', error);
    throw error;
  }
}
async function callBackendUpdateProduct(id, product) {
  try {
    // Prepare data for API
    const productData = {
      id: id,
      name: product.title || product.name,
      title: product.title || product.name,
      price: product.price,
      category: product.category || '',
      description: product.description || '',
      image: product.image || ''
    };
    
    // Create FormData for file upload if image is a File object
    let body;
    let contentType = 'application/json';
    
    if (product.imageFile && product.imageFile instanceof File) {
      // Use FormData for file upload
      body = new FormData();
      body.append('id', id);
      body.append('name', productData.name);
      body.append('title', productData.title);
      body.append('price', productData.price);
      body.append('category', productData.category);
      body.append('description', productData.description);
      body.append('image', product.imageFile);
      contentType = null; // Let browser set Content-Type with boundary for FormData
    } else {
      // Use JSON for regular data
      body = JSON.stringify(productData);
    }
    
    const options = {
      method: 'POST',
      credentials: 'include',
      body: body
    };
    
    if (contentType) {
      options.headers = { 'Content-Type': contentType };
    }
    
    const response = await fetch(`api_product_update.php?id=${id}`, options);
    const data = await response.json();
    
    if (!response.ok || !data.ok) {
      throw new Error(data.error || 'Failed to update product');
    }
    
    return data.product || Object.assign({ id }, product);
  } catch (error) {
    console.error('Error updating product:', error);
    throw error;
  }
}
async function createOrder(orderData) {
  // Create order in database (without payment processing)
  try {
    return await requestJSON('create_order.php', {
      method: 'POST',
      headers: { 
        'Content-Type': 'application/json',
        'Accept': 'application/json'
      },
      body: JSON.stringify(orderData),
      credentials: 'include'
    });
  } catch (err) {
    console.error('Create order error:', err);
    throw err;
  }
}


async function requestJSON(url, options = {}) {
  // Check if page is opened via file:// protocol
  if (window.location.protocol === 'file:') {
    throw new Error('Please access this page through a web server. Open via HTTP instead of double-clicking the file.');
  }

  // Set default options with credentials
  const defaultOptions = {
    method: 'GET', // Default method
    credentials: 'include',
    headers: {
      'Content-Type': 'application/json',
      'Accept': 'application/json'
    }
  };
  
  // Merge with provided options - options.method will override default if provided
  const finalOptions = {
    ...defaultOptions,
    ...options,
    headers: {
      ...defaultOptions.headers,
      ...(options.headers || {})
    }
  };
  
  // Ensure method is explicitly set (options.method takes precedence)
  if (options.method) {
    finalOptions.method = options.method;
  }

  let res;
  try {
    res = await fetch(url, finalOptions);
  } catch (err) {
    if (err.message === 'Failed to fetch' || err.name === 'TypeError') {
      const protocol = window.location.protocol;
      const host = window.location.host;
      if (!host || host === '') {
        throw new Error('Cannot reach the server. Please access this page through a web server.');
      }
      throw new Error(`Cannot reach the server at ${window.location.origin}/${url}. Ensure XAMPP Apache is running.`);
    }
    throw err;
  }

  const text = await res.text();

  // Handle 405 Method Not Allowed specifically
  if (res.status === 405) {
    let errorMsg = 'Method not allowed (405). The server rejected the request method.';
    try {
      const errorData = JSON.parse(text);
      if (errorData.debug) {
        errorMsg += ' ' + errorData.debug;
      }
      if (errorData.received_method) {
        errorMsg += ` Received: ${errorData.received_method}, Expected: POST`;
      }
    } catch (e) {
      // Not JSON, use default message
    }
    throw new Error(errorMsg);
  }
  let data = {};
  if (text) {
    try {
      data = JSON.parse(text);
    } catch (err) {
      const cleaned = text.replace(/<[^>]*>/g, '').trim();
      throw new Error(cleaned || `Unexpected server response (${res.status})`);
    }
  }

  if (!res.ok || data.ok === false) {
    const message = (data && data.error) ? data.error : `Request failed (${res.status})`;
    throw new Error(message);
  }

  return data;
}

// Upload product image to the server and return the hosted URL
async function uploadProductImage(file) {
  const body = new FormData();
  body.append('id_card', file);
  body.append('ajax', '1');
  const res = await fetch('upload.php', {
    method: 'POST',
    body
  });
  if (!res.ok) {
    throw new Error('Upload failed. Please try again.');
  }
  const data = await res.json().catch(() => null);
  if (!data || !data.ok || !data.url) {
    throw new Error(data && data.error ? data.error : 'Upload failed.');
  }
  return data.url;
}

// ------------------ Event listeners ------------------
document.addEventListener('click', async e => {
  const add = e.target.dataset.add;
  if (add) {
    e.stopPropagation(); // Prevent event bubbling
    await addToCart(add);
    return; // Prevent further processing
  }

  const edit = e.target.dataset.edit;
  if (edit) {
    if (!requireAdmin()) return;
    const products = await loadProducts();
    const p = products.find(x => x.id == edit || x.id === edit);
    openEditor('edit', p);
  }

  const inc = e.target.dataset.inc;
  if (inc) {
    try {
      const itemId = typeof inc === 'string' ? parseInt(inc) || inc : inc;
      let c = loadCart();
      const it = c.find(i => {
        const iId = typeof i.id === 'string' ? parseInt(i.id) || i.id : i.id;
        return iId == itemId || iId === itemId;
      });
      if (it) {
        it.qty = (parseInt(it.qty) || 0) + 1;
        saveCart(c);
      }
    } catch (error) {
      console.error('Error incrementing cart item:', error);
      toast('Error updating cart. Please try again.');
    }
  }

  const dec = e.target.dataset.dec;
  if (dec) {
    try {
      const itemId = typeof dec === 'string' ? parseInt(dec) || dec : dec;
      let c = loadCart();
      const it = c.find(i => {
        const iId = typeof i.id === 'string' ? parseInt(i.id) || i.id : i.id;
        return iId == itemId || iId === itemId;
      });
      if (it) {
        it.qty = (parseInt(it.qty) || 0) - 1;
        if (it.qty <= 0) {
          c = c.filter(x => {
            const xId = typeof x.id === 'string' ? parseInt(x.id) || x.id : x.id;
            return !(xId == itemId || xId === itemId);
          });
        }
        saveCart(c);
      }
    } catch (error) {
      console.error('Error decrementing cart item:', error);
      toast('Error updating cart. Please try again.');
    }
  }
});

// Cart modal functionality
document.getElementById('openCartBtn').addEventListener('click', () => {
  const cartModal = document.getElementById('cartModal');
  if (cartModal) {
    cartModal.style.display = 'flex';
  }
});

// Close cart modal
const closeCartBtn = document.getElementById('closeCartBtn');
if (closeCartBtn) {
  closeCartBtn.addEventListener('click', () => {
    const cartModal = document.getElementById('cartModal');
    if (cartModal) {
      cartModal.style.display = 'none';
    }
  });
}

// Close cart modal when clicking outside
const cartModal = document.getElementById('cartModal');
if (cartModal) {
  cartModal.addEventListener('click', (e) => {
    if (e.target === cartModal) {
      cartModal.style.display = 'none';
    }
  });
}

document.getElementById('openAddProduct').addEventListener('click', () => {
  if (!requireAdmin()) return;
  openEditor('new', null);
  document.getElementById('productForm').reset();
  document.getElementById('productForm').elements['id'].value = '';
});

document.getElementById('cancelEdit').addEventListener('click', closeEditor);

document.getElementById('productForm').addEventListener('submit', async function(ev) {
  ev.preventDefault();
  if (!requireAdmin()) return;
  const fd = new FormData(this);
  const fileInput = this.elements['imageFile'];
  let currentImage = (fd.get('image') || '').trim();

  if (fileInput && fileInput.files && fileInput.files.length > 0) {
    try {
      const uploadedUrl = await uploadProductImage(fileInput.files[0]);
      currentImage = uploadedUrl;
      this.elements['image'].value = uploadedUrl;
    } catch (err) {
      toast(err.message || 'Image upload failed');
      return;
    }
  }

  if (!currentImage) {
    toast('Please upload an image before saving.');
    return;
  }

  const model = {
    title: fd.get('title'),
    description: fd.get('description'),
    price: parseFloat(fd.get('price') || 0),
    stock: parseInt(fd.get('stock') || 0),
    image: currentImage
  };
  const id = fd.get('id');
  
  // Save to backend (database)
  if (id) {
    await callBackendUpdateProduct(id, model);
    toast('Product updated');
  } else {
    await callBackendCreateProduct(model);
    toast('Product created');
  }
  
  // Clear cache to force reload from database
  cachedProducts = null;
  productsLoadTime = 0;
  
  closeEditor();
  // Force refresh products from API
  await renderProducts(true);
  updateCartUI();
});

document.getElementById('checkoutForm').addEventListener('submit', async function(ev) {
  ev.preventDefault();
  const cart = loadCart();
  if (cart.length === 0) { 
    toast('Cart is empty'); 
    return; 
  }
  
  const submitBtn = this.querySelector('button[type="submit"]');
  const originalText = submitBtn.textContent;
  submitBtn.disabled = true;
  submitBtn.textContent = 'Processing...';
  
  const fd = new FormData(this);
  const mpesaCode = (fd.get('mpesa_code') || '').trim().toUpperCase();
  const order = {
    name: fd.get('name'),
    email: fd.get('email'),
    phone: fd.get('phone'),
    county: fd.get('county'),
    division: fd.get('division'),
    address: fd.get('address'),
    payment_method: fd.get('payment_method') || 'mpesa',
    mpesa_code: mpesaCode || null,
    items: cart,
    total: cart.reduce((s, i) => {
      const price = parseFloat(i.price) || 0;
      const qty = parseInt(i.qty) || 0;
      return s + (price * qty);
    }, 0)
  };

  // Validate Kenyan phone number format
  const phoneDigits = order.phone.replace(/\D+/g, '');
  const phoneStr = order.phone.trim();
  
  // Check if it's a valid Kenyan mobile number format
  // Accepts: 0712345678, +254712345678, 254712345678, 712345678
  let isValid = false;
  if (phoneStr.match(/^(0|\+254|254)?7\d{8}$/)) {
    isValid = true;
  } else if (phoneDigits.length >= 9 && phoneDigits.length <= 12) {
    // Additional check: should start with 7, 07, 2547, or +2547
    if (phoneDigits.startsWith('7') || phoneDigits.startsWith('07') || phoneDigits.startsWith('2547')) {
      isValid = true;
    }
  }
  
  if (!isValid) {
    toast('Please enter a valid Kenyan phone number (e.g. 0712345678)');
    submitBtn.disabled = false;
    submitBtn.textContent = originalText;
    return;
  }

  // Create order with manual M-Pesa payment
  try {
    submitBtn.textContent = 'Creating order...';
    
    const orderResponse = await createOrder(order);
    
    if (orderResponse.ok && orderResponse.order_id) {
      // Clear cart on success
      localStorage.removeItem('cart');
      updateCartUI();
      
      // Show payment instructions modal
      showPaymentInstructions(
        orderResponse.order_id,
        order.total,
        order.name,
        order.phone,
        order.items || cart,
        {
          address: order.address,
          county: order.county,
          division: order.division
        }
      );
      
      // Reset form and hide checkout section
      this.reset();
      const checkoutSection = document.getElementById('checkoutSection');
      if (checkoutSection) {
        checkoutSection.style.display = 'none';
      }
      
      // Close cart modal after successful order
      const cartModal = document.getElementById('cartModal');
      if (cartModal) {
        cartModal.style.display = 'none';
      }
    } else {
      toast(orderResponse.error || 'Failed to create order. Please try again.');
      submitBtn.disabled = false;
      submitBtn.textContent = originalText;
    }
  } catch (err) {
    toast(err.message || 'Order creation failed. Please try again.');
    console.error('Order Error:', err);
    submitBtn.disabled = false;
    submitBtn.textContent = originalText;
  }
});

// Show checkout form when "Place Order" button is clicked
document.addEventListener('DOMContentLoaded', function() {
  const showCheckoutBtn = document.getElementById('showCheckoutBtn');
  const checkoutSection = document.getElementById('checkoutSection');
  
  if (showCheckoutBtn && checkoutSection) {
    showCheckoutBtn.addEventListener('click', function() {
      checkoutSection.style.display = 'block';
      showCheckoutBtn.style.display = 'none';
      // Scroll to checkout form
      checkoutSection.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      
      // Setup scroll navigation buttons
      setupCheckoutScrollNavigation();
    });
  }
  
  // Setup scroll navigation for checkout section
  function setupCheckoutScrollNavigation() {
    const scrollUpBtn = document.getElementById('checkoutScrollUp');
    const scrollDownBtn = document.getElementById('checkoutScrollDown');
    const cartModalCard = document.getElementById('cartModalCard');
    const checkoutSection = document.getElementById('checkoutSection');
    if (!scrollUpBtn || !scrollDownBtn || !cartModalCard) return;
    
    function updateScrollButtons() {
      // Only show buttons when checkout section is visible
      const isCheckoutVisible = checkoutSection && checkoutSection.style.display !== 'none';
      if (!isCheckoutVisible) {
        scrollUpBtn.style.display = 'none';
        scrollDownBtn.style.display = 'none';
        return;
      }
      
      const card = cartModalCard;
      const scrollTop = card.scrollTop;
      const scrollHeight = card.scrollHeight;
      const clientHeight = card.clientHeight;
      const isScrollable = scrollHeight > clientHeight;
      
      if (isScrollable) {
        scrollUpBtn.style.display = scrollTop > 50 ? 'flex' : 'none';
        scrollDownBtn.style.display = (scrollTop + clientHeight < scrollHeight - 50) ? 'flex' : 'none';
      } else {
        scrollUpBtn.style.display = 'none';
        scrollDownBtn.style.display = 'none';
      }
    }
    
    cartModalCard.addEventListener('scroll', updateScrollButtons);
    // Check on resize
    window.addEventListener('resize', updateScrollButtons);
    // Initial check
    setTimeout(updateScrollButtons, 100);
    
    // Also update when checkout section visibility changes
    if (checkoutSection) {
      const observer = new MutationObserver(updateScrollButtons);
      observer.observe(checkoutSection, { attributes: true, attributeFilter: ['style'] });
    }
  }
  
  // Initialize if checkout section is already visible
  if (checkoutSection && checkoutSection.style.display !== 'none') {
    setupCheckoutScrollNavigation();
  }
  
  // Send form details to WhatsApp button
  const sendToWhatsAppBtn = document.getElementById('sendToWhatsAppBtn');
  if (sendToWhatsAppBtn) {
    sendToWhatsAppBtn.addEventListener('click', function() {
      sendFormDetailsToWhatsApp();
    });
  }
});

// Function to send form details to WhatsApp
function sendFormDetailsToWhatsApp() {
  const form = document.getElementById('checkoutForm');
  if (!form) {
    toast('Form not found');
    return;
  }
  
  // Get form data
  const fd = new FormData(form);
  const name = fd.get('name') || '';
  const email = fd.get('email') || '';
  const phone = fd.get('phone') || '';
  const county = fd.get('county') || '';
  const division = fd.get('division') || '';
  const address = fd.get('address') || '';
  
  // Validate required fields
  if (!name || !email || !phone || !county || !division || !address) {
    toast('Please fill in all required fields before sending to WhatsApp');
    return;
  }
  
  // Get cart items
  const cart = loadCart();
  if (cart.length === 0) {
    toast('Cart is empty. Please add items to cart first');
    return;
  }
  
  // Calculate total
  const total = cart.reduce((s, i) => {
    const price = parseFloat(i.price) || 0;
    const qty = parseInt(i.qty) || 0;
    return s + (price * qty);
  }, 0);
  
  // Format order items
  let itemsText = '';
  cart.forEach(item => {
    const itemName = item.title || item.name || 'Product';
    const itemQty = item.qty || item.quantity || 1;
    const itemPrice = (item.price || 0).toFixed(2);
    const itemTotal = ((item.price || 0) * itemQty).toFixed(2);
    itemsText += `\n• ${itemName} × ${itemQty} = KSh ${itemTotal}`;
  });
  
  // Format shipping address
  let shippingText = address;
  if (division) {
    shippingText += `, ${division}`;
  }
  if (county) {
    shippingText += `, ${county}`;
  }
  
  // Get paybill details
  const paybill = document.getElementById('checkoutPaybill')?.textContent || '247247';
  const account = document.getElementById('checkoutAccount')?.textContent || '0705399169';
  
  // Create WhatsApp message
  const whatsappMessage = `🛒 *NEW ORDER REQUEST*

👤 *Customer Details:*
• Name: ${name}
• Email: ${email}
• Phone: ${phone}
• Address: ${shippingText}

📦 *Order Items:*
${itemsText}

💰 *Payment Details:*
• Paybill: ${paybill}
• Account: ${account}
• Total Amount: KSh ${total.toFixed(2)}

⏰ Requested: ${new Date().toLocaleString('en-KE', { timeZone: 'Africa/Nairobi' })}

Please process this order. Thank you!`;
  
  // Encode message for WhatsApp URL
  const encodedMessage = encodeURIComponent(whatsappMessage);
  
  // Open WhatsApp with pre-filled message
  const whatsappUrl = `https://wa.me/254705399169?text=${encodedMessage}`;
  
  // Open in new window/tab
  window.open(whatsappUrl, '_blank');
  
  toast('Opening WhatsApp with order details...');
}

(async function init() {
  updateCartUI();
  await refreshAdminStatus();
  await renderProducts();
  updateAdminUI();
})();

// ------------------ Admin auth helpers ------------------
function toggleAdminLoginModal(show) {
  document.getElementById('adminLoginModal').style.display = show ? 'flex' : 'none';
  document.getElementById('adminLoginError').style.display = 'none';
  document.getElementById('adminLoginForm').reset();
}

function requireAdmin() {
  if (!adminLoggedIn) {
    toast('Admin login required');
    window.location.href = 'login.php';
    return false;
  }
  return true;
}

function updateAdminUI() {
  const adminPanel = document.getElementById('adminPanel');
  const loginBtn = document.getElementById('adminLoginBtn');
  const logoutBtn = document.getElementById('adminLogoutBtn');
  adminPanel.style.display = adminLoggedIn ? 'block' : 'none';
  if (loginBtn) loginBtn.style.display = adminLoggedIn ? 'none' : 'inline-block';
  if (logoutBtn) logoutBtn.style.display = adminLoggedIn ? 'inline-block' : 'none';
  document.querySelectorAll('[data-edit]').forEach(btn => {
    btn.style.display = adminLoggedIn ? 'inline-block' : 'none';
  });
}

async function refreshAdminStatus() {
  try {
    const data = await requestJSON('admin_status.php', { credentials: 'include' });
    adminLoggedIn = !!data.loggedIn;
    adminEmail = data.email || '';
  } catch (err) {
    adminLoggedIn = false;
    adminEmail = '';
  }
}

// Admin login button is now a link to login.php, no event listener needed
document.getElementById('closeAdminLogin').addEventListener('click', () => toggleAdminLoginModal(false));

// Password visibility toggle for admin login modal
const toggleAdminPasswordBtn = document.getElementById('toggleAdminPassword');
const adminPasswordInput = document.getElementById('adminPasswordInput');
if (toggleAdminPasswordBtn && adminPasswordInput) {
  toggleAdminPasswordBtn.addEventListener('click', function() {
    const type = adminPasswordInput.getAttribute('type') === 'password' ? 'text' : 'password';
    adminPasswordInput.setAttribute('type', type);
    toggleAdminPasswordBtn.textContent = type === 'password' ? '👁️' : '🙈';
  });
}

document.getElementById('adminLogoutBtn').addEventListener('click', async () => {
  try {
    await requestJSON('admin_logout.php', { method: 'POST', credentials: 'include' });
    adminLoggedIn = false;
    adminEmail = '';
    renderProducts().then(() => {
      updateAdminUI();
    });
    toast('Logged out');
  } catch (err) {
    toast(err.message || 'Logout failed');
  }
});

document.getElementById('adminLoginForm').addEventListener('submit', async e => {
  e.preventDefault();
  const submitBtn = document.getElementById('adminLoginSubmitBtn');
  const errorBox = document.getElementById('adminLoginError');
  const originalBtnText = submitBtn.textContent;
  
  // Reset error display
  errorBox.style.display = 'none';
  
  // Disable button and show loading state
  submitBtn.disabled = true;
  submitBtn.textContent = 'Logging in...';
  
  const fd = new FormData(e.target);
  const payload = {
    email: fd.get('email')?.trim() || '',
    password: fd.get('password') || ''
  };
  
  // Basic client-side validation
  if (!payload.email || !payload.email.includes('@')) {
    errorBox.textContent = 'Please enter a valid email address';
    errorBox.style.display = 'block';
    submitBtn.disabled = false;
    submitBtn.textContent = originalBtnText;
    return;
  }
  
  if (!payload.password) {
    errorBox.textContent = 'Password is required';
    errorBox.style.display = 'block';
    submitBtn.disabled = false;
    submitBtn.textContent = originalBtnText;
    return;
  }
  
  try {
    // Ensure we're using POST method explicitly
    const loginOptions = {
      method: 'POST',
      headers: { 
        'Content-Type': 'application/json',
        'Accept': 'application/json'
      },
      body: JSON.stringify(payload),
      credentials: 'include'
    };
    
    const data = await requestJSON('admin_login.php', loginOptions);
    
    if (data.ok) {
    adminLoggedIn = true;
    adminEmail = data.email;
    toggleAdminLoginModal(false);
    renderProducts().then(() => {
      updateAdminUI();
    });
      toast('Admin logged in successfully');
    } else {
      throw new Error(data.error || 'Login failed');
    }
  } catch (err) {
    errorBox.textContent = err.message || 'Login failed. Please check your credentials.';
    errorBox.style.display = 'block';
    // Focus on password field for retry
    if (adminPasswordInput) {
      adminPasswordInput.focus();
    }
  } finally {
    // Re-enable button
    submitBtn.disabled = false;
    submitBtn.textContent = originalBtnText;
  }
});
