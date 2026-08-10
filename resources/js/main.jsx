import React from 'react';
import ReactDOM from 'react-dom/client';
import { BrowserRouter } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { Toaster } from 'react-hot-toast';
import { AuthProvider } from './contexts/AuthContext';
import App from './App';
import 'bootstrap/dist/js/bootstrap.bundle.min.js';
import './styles/app.css';

// Route prefixes that are NOT company slugs — these sit at the root level
const ROOT_PREFIXES = new Set(['sa', 'login', 'register', 'forgot-password', 'reset-password']);

function getBasename() {
  const first = window.location.pathname.split('/').filter(Boolean)[0] || '';
  return first && !ROOT_PREFIXES.has(first) ? `/${first}` : '';
}

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      retry: 1,
      staleTime: 30_000,
      refetchOnWindowFocus: false,
    },
  },
});

ReactDOM.createRoot(document.getElementById('root')).render(
  <React.StrictMode>
    <QueryClientProvider client={queryClient}>
      <BrowserRouter basename={getBasename()}>
        <AuthProvider>
          <App />
          <Toaster
            position="top-right"
            toastOptions={{
              duration: 4000,
              style: { fontSize: '14px' },
              success: { iconTheme: { primary: '#198754', secondary: '#fff' } },
              error:   { iconTheme: { primary: '#dc3545', secondary: '#fff' } },
            }}
          />
        </AuthProvider>
      </BrowserRouter>
    </QueryClientProvider>
  </React.StrictMode>
);
