// Global Functions
function showAlert(message, type = "success") {
  const alertDiv = document.createElement("div")
  alertDiv.className = `alert alert-${type} alert-dismissible fade show position-fixed top-0 start-50 translate-middle-x mt-3`
  alertDiv.style.zIndex = "9999"
  alertDiv.style.minWidth = "300px"
  alertDiv.innerHTML = `
        ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `

  document.body.appendChild(alertDiv)

  setTimeout(() => {
    alertDiv.remove()
  }, 5000)
}

function showLoading() {
  const overlay = document.createElement("div")
  overlay.className = "spinner-overlay"
  overlay.id = "loading-overlay"
  overlay.innerHTML =
    '<div class="spinner-border text-light" style="width: 3rem; height: 3rem;" role="status"><span class="visually-hidden">Loading...</span></div>'
  document.body.appendChild(overlay)
}

function hideLoading() {
  const overlay = document.getElementById("loading-overlay")
  if (overlay) {
    overlay.remove()
  }
}

function confirmDelete(message = "Are you sure you want to delete this item?") {
  return confirm(message)
}

function formatCurrency(amount) {
  return (
    "₱" +
    Number.parseFloat(amount)
      .toFixed(2)
      .replace(/\d(?=(\d{3})+\.)/g, "$&,")
  )
}

function formatDate(dateString) {
  const date = new Date(dateString)
  return date.toLocaleDateString("en-US", {
    year: "numeric",
    month: "short",
    day: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  })
}

// Auto-hide alerts after 5 seconds
document.addEventListener("DOMContentLoaded", () => {
  const alerts = document.querySelectorAll(".alert:not(.alert-permanent)")
  alerts.forEach((alert) => {
    setTimeout(() => {
      alert.remove()
    }, 5000)
  })
})

// Confirm before delete
document.addEventListener("click", (e) => {
  if (e.target.classList.contains("confirm-delete") || e.target.closest(".confirm-delete")) {
    if (!confirmDelete()) {
      e.preventDefault()
      return false
    }
  }
})

// Number input validation
document.addEventListener("input", (e) => {
  if (e.target.type === "number" && e.target.min !== undefined) {
    if (Number.parseFloat(e.target.value) < Number.parseFloat(e.target.min)) {
      e.target.value = e.target.min
    }
  }
})
