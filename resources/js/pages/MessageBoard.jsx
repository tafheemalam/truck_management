import React, { useState, useRef, useEffect } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import { messageService, shipmentService } from '../api/client';
import { useAuth } from '../contexts/AuthContext';
import StatusBadge from '../components/common/StatusBadge';
import LoadingSpinner from '../components/common/LoadingSpinner';
import { formatDateTime } from '../utils/format';

function FileIcon({ mimeType }) {
  if (mimeType?.startsWith('image/'))          return <i className="bi bi-file-image text-info" />;
  if (mimeType === 'application/pdf')           return <i className="bi bi-file-pdf text-danger" />;
  if (mimeType?.includes('word'))               return <i className="bi bi-file-word text-primary" />;
  if (mimeType?.includes('excel') || mimeType?.includes('spreadsheet'))
                                                return <i className="bi bi-file-excel text-success" />;
  return <i className="bi bi-file-earmark text-secondary" />;
}

function formatSize(bytes) {
  if (!bytes) return '';
  if (bytes >= 1048576) return `${(bytes / 1048576).toFixed(1)} MB`;
  return `${Math.round(bytes / 1024)} KB`;
}

export default function MessageBoard() {
  const { user }        = useAuth();
  const queryClient     = useQueryClient();
  const fileInputRef    = useRef();
  const messagesEndRef  = useRef();

  const [selectedThread, setSelectedThread] = useState('general'); // 'general' | shipment id string
  const [body,           setBody]           = useState('');
  const [pendingFiles,   setPendingFiles]   = useState([]);

  // Shipments for left-panel list
  const { data: shipmentsData } = useQuery({
    queryKey: ['shipments-board'],
    queryFn:  () => shipmentService.list({ per_page: 200 }),
  });
  const shipments = shipmentsData?.data || [];

  // Messages for the selected thread
  const threadShipmentId = selectedThread === 'general' ? null : selectedThread;

  const { data: messagesData, isLoading: messagesLoading } = useQuery({
    queryKey:        ['messages', selectedThread],
    queryFn:         () => messageService.list(threadShipmentId),
    refetchInterval: 15000,
  });
  const messages = messagesData?.data || [];

  // Auto-scroll to bottom when messages change
  useEffect(() => {
    messagesEndRef.current?.scrollIntoView({ behavior: 'smooth' });
  }, [messages]);

  const sendMutation = useMutation({
    mutationFn: (fd) => messageService.send(fd),
    onSuccess: () => {
      setBody('');
      setPendingFiles([]);
      if (fileInputRef.current) fileInputRef.current.value = '';
      queryClient.invalidateQueries({ queryKey: ['messages', selectedThread] });
    },
    onError: (err) => toast.error(err.userMessage || 'Failed to send message'),
  });

  const deleteMutation = useMutation({
    mutationFn: (id) => messageService.delete(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['messages', selectedThread] });
    },
    onError: (err) => toast.error(err.userMessage || 'Failed to delete message'),
  });

  const handleSend = (e) => {
    e.preventDefault();
    if (!body.trim() && pendingFiles.length === 0) {
      toast.error('Enter a message or attach a file');
      return;
    }
    const fd = new FormData();
    fd.append('body', body);
    if (threadShipmentId) fd.append('shipment_id', threadShipmentId);
    pendingFiles.forEach((f) => fd.append('files[]', f));
    sendMutation.mutate(fd);
  };

  const handleKeyDown = (e) => {
    if (e.key === 'Enter' && !e.shiftKey) {
      e.preventDefault();
      handleSend(e);
    }
  };

  const handleFileChange = (e) => {
    setPendingFiles(Array.from(e.target.files));
  };

  const removeFile = (idx) => {
    setPendingFiles((prev) => prev.filter((_, i) => i !== idx));
  };

  const switchThread = (thread) => {
    setSelectedThread(thread);
    setBody('');
    setPendingFiles([]);
    if (fileInputRef.current) fileInputRef.current.value = '';
  };

  const selectedShipment = shipments.find((s) => String(s.id) === String(selectedThread));
  const threadTitle = selectedThread === 'general'
    ? 'General Discussion'
    : selectedShipment?.summary || selectedShipment?.order_no || `Ticket #${selectedThread}`;

  return (
    <div>
      <div className="page-header">
        <h1 className="page-title">
          <i className="bi bi-chat-dots me-2 text-primary" />
          Message Board
        </h1>
      </div>

      <div className="d-flex gap-4 align-items-start">
        {/* ── Left panel: thread list ────────────────────────────── */}
        <div className="report-sidebar" style={{ flexShrink: 0, width: 450 }}>
          <div className="content-card h-100">
            <div className="p-2">
              <nav className="nav flex-column gap-1">
                {/* General Discussion */}
                <button
                  className={`nav-link ${selectedThread === 'general' ? 'active' : ''}`}
                  onClick={() => switchThread('general')}
                >
                  <i className="bi bi-chat-heart" />
                  General Discussion
                </button>

                {shipments.length > 0 && (
                  <>
                    <div
                      className="px-2 mt-2 mb-1"
                      style={{ fontSize: '0.68rem', fontWeight: 700, color: 'rgba(255,255,255,0.45)', textTransform: 'uppercase', letterSpacing: '0.05em' }}
                    >
                      Tickets
                    </div>

                    {shipments.map((s) => {
                      const isActive = String(selectedThread) === String(s.id);
                      return (
                        <button
                          key={s.id}
                          className={`nav-link ${isActive ? 'active' : ''}`}
                          onClick={() => switchThread(String(s.id))}
                          style={{ flexDirection: 'column', alignItems: 'flex-start', gap: 2, padding: '6px 10px' }}
                        >
                          <div className="d-flex align-items-center gap-2 w-100">
                            <i className="bi bi-truck flex-shrink-0" style={{ fontSize: '0.8rem' }} />
                            <span style={{
                              fontSize: '0.8rem',
                              overflow: 'hidden',
                              display: '-webkit-box',
                              WebkitLineClamp: 2,
                              WebkitBoxOrient: 'vertical',
                              wordBreak: 'break-word',
                            }}>
                              {s.summary || s.order_no || `#${s.id}`}
                            </span>
                          </div>
                          <span
                            style={{
                              fontSize: '0.68rem',
                              opacity: 0.65,
                              paddingLeft: '1.2rem',
                              fontWeight: 400,
                            }}
                          >
                            {s.status}
                          </span>
                        </button>
                      );
                    })}
                  </>
                )}
              </nav>
            </div>
          </div>
        </div>

        {/* ── Right panel: message thread ───────────────────────── */}
        <div className="flex-grow-1 min-width-0">
          <div
            className="content-card d-flex flex-column"
            style={{ height: 'calc(100vh - 210px)', minHeight: 520 }}
          >
            {/* Thread header */}
            <div className="card-header-custom d-flex align-items-center justify-content-between flex-shrink-0">
              <span>
                <i className="bi bi-chat-dots me-2" />
                {threadTitle}
              </span>
              {selectedShipment && (
                <StatusBadge status={selectedShipment.status} />
              )}
            </div>

            {/* Messages */}
            <div
              className="flex-grow-1 overflow-auto p-3"
              style={{ background: '#f5f6fa' }}
            >
              {messagesLoading ? (
                <LoadingSpinner />
              ) : messages.length === 0 ? (
                <div className="text-center text-muted py-5">
                  <i className="bi bi-chat fs-2 d-block mb-2 opacity-25" />
                  No messages yet — start the conversation!
                </div>
              ) : (
                <div className="d-flex flex-column gap-3">
                  {messages.map((m) => {
                    const isOwn = m.user_id === user?.id;
                    const name  = m.user
                      ? (m.user.full_name || `${m.user.first_name ?? ''} ${m.user.last_name ?? ''}`.trim())
                      : 'User';

                    return (
                      <div
                        key={m.id}
                        className={`d-flex ${isOwn ? 'justify-content-end' : 'justify-content-start'}`}
                      >
                        <div style={{ maxWidth: '72%', minWidth: 120 }}>
                          {/* Meta row */}
                          <div
                            className={`d-flex align-items-center gap-2 mb-1 ${isOwn ? 'justify-content-end' : ''}`}
                          >
                            {!isOwn && (
                              <span style={{ fontSize: '0.78rem', fontWeight: 600, color: '#495057' }}>
                                {name}
                              </span>
                            )}
                            <span style={{ fontSize: '0.71rem', color: '#adb5bd' }}>
                              {formatDateTime(m.created_at)}
                            </span>
                            {isOwn && (
                              <button
                                className="btn btn-link p-0 text-danger"
                                style={{ fontSize: '0.75rem', lineHeight: 1, opacity: 0.6 }}
                                title="Delete"
                                onClick={() => deleteMutation.mutate(m.id)}
                              >
                                <i className="bi bi-trash3" />
                              </button>
                            )}
                          </div>

                          {/* Bubble */}
                          <div
                            className={`rounded-3 px-3 py-2 ${isOwn ? 'bg-primary text-white' : 'bg-white border'}`}
                            style={{ fontSize: '0.9rem', boxShadow: '0 1px 3px rgba(0,0,0,0.07)' }}
                          >
                            {m.body && (
                              <p className="mb-0" style={{ whiteSpace: 'pre-wrap', wordBreak: 'break-word' }}>
                                {m.body}
                              </p>
                            )}

                            {/* Attachments */}
                            {m.attachments?.length > 0 && (
                              <div
                                className={`d-flex flex-wrap gap-2 ${m.body ? 'mt-2 pt-2' : ''}`}
                                style={m.body ? { borderTop: `1px solid ${isOwn ? 'rgba(255,255,255,0.25)' : '#dee2e6'}` } : {}}
                              >
                                {m.attachments.map((att) => (
                                  <a
                                    key={att.id}
                                    href={`/uploads/msg/${att.stored_path}`}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className={`d-flex align-items-center gap-1 rounded px-2 py-1 text-decoration-none ${
                                      isOwn
                                        ? 'text-white'
                                        : 'bg-light text-dark border'
                                    }`}
                                    style={{
                                      fontSize: '0.77rem',
                                      maxWidth: 200,
                                      background: isOwn ? 'rgba(255,255,255,0.18)' : undefined,
                                    }}
                                    title={att.original_name}
                                  >
                                    <FileIcon mimeType={att.mime_type} />
                                    <span className="text-truncate flex-grow-1">{att.original_name}</span>
                                    <span style={{ opacity: 0.55, whiteSpace: 'nowrap', flexShrink: 0 }}>
                                      {formatSize(att.file_size)}
                                    </span>
                                    <i className="bi bi-box-arrow-up-right flex-shrink-0" style={{ fontSize: '0.65rem', opacity: 0.7 }} />
                                  </a>
                                ))}
                              </div>
                            )}
                          </div>
                        </div>
                      </div>
                    );
                  })}
                  <div ref={messagesEndRef} />
                </div>
              )}
            </div>

            {/* ── Composer ──────────────────────────────────────── */}
            <div className="flex-shrink-0 border-top bg-white" style={{ padding: '12px 16px' }}>
              {/* Pending file chips */}
              {pendingFiles.length > 0 && (
                <div className="d-flex flex-wrap gap-2 mb-2">
                  {pendingFiles.map((f, i) => (
                    <span
                      key={i}
                      className="badge bg-light text-dark border d-flex align-items-center gap-1"
                      style={{ fontSize: '0.78rem', fontWeight: 400 }}
                    >
                      <i className="bi bi-paperclip" />
                      <span className="text-truncate" style={{ maxWidth: 140 }}>{f.name}</span>
                      <button
                        type="button"
                        className="btn-close ms-1"
                        style={{ fontSize: '0.45rem' }}
                        onClick={() => removeFile(i)}
                      />
                    </span>
                  ))}
                </div>
              )}

              <form onSubmit={handleSend} className="d-flex gap-2 align-items-end">
                <textarea
                  className="form-control flex-grow-1"
                  rows={2}
                  placeholder="Type a message… (Enter to send, Shift+Enter for newline)"
                  value={body}
                  onChange={(e) => setBody(e.target.value)}
                  onKeyDown={handleKeyDown}
                  style={{ resize: 'none', fontSize: '0.9rem' }}
                />
                <div className="d-flex flex-column gap-1">
                  <button
                    type="button"
                    className="btn btn-outline-secondary btn-sm px-3"
                    onClick={() => fileInputRef.current?.click()}
                    title="Attach files (jpg, png, gif, pdf, doc, xls, txt, csv)"
                  >
                    <i className="bi bi-paperclip" />
                  </button>
                  <button
                    type="submit"
                    className="btn btn-primary btn-sm px-3"
                    disabled={sendMutation.isPending}
                    title="Send"
                  >
                    {sendMutation.isPending
                      ? <span className="spinner-border spinner-border-sm" />
                      : <i className="bi bi-send-fill" />}
                  </button>
                </div>
              </form>

              <input
                ref={fileInputRef}
                type="file"
                multiple
                className="d-none"
                accept=".jpg,.jpeg,.png,.gif,.pdf,.doc,.docx,.xls,.xlsx,.txt,.csv"
                onChange={handleFileChange}
              />
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
