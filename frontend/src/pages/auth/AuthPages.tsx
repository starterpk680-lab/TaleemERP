import React, { useEffect, useRef, useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { Eye, EyeOff, Loader2, Mail, Lock, KeyRound } from 'lucide-react';
import { SplitAuthLayout } from '../../components/layout/SplitAuthLayout';
import { apiClient } from '../../api/client';
import { useToast } from '../../context/ToastContext';

export const LoginPage: React.FC = () => {
  const navigate = useNavigate();
  const { showToast } = useToast();
  const [identifier, setIdentifier] = useState('');
  const [password, setPassword] = useState('');
  const [rememberMe, setRememberMe] = useState(false);
  const [showPassword, setShowPassword] = useState(false);
  const [loading, setLoading] = useState(false);

  useEffect(() => {
    const token = localStorage.getItem('erp_auth_token');
    if (token) {
      const target = localStorage.getItem('erp_dashboard_path') || '/app/demo-school';
      navigate(target, { replace: true });
    }
  }, [navigate]);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setLoading(true);
    try {
      const res = await apiClient.post('/auth/login', {
        identifier,
        password,
        remember_me: rememberMe,
      });
      localStorage.setItem('erp_auth_token', res.data.data.token);
      showToast('success', 'Welcome Back', 'Signed in successfully.');
      const user = res.data.data.user;
      if (user.is_super_admin) {
        localStorage.setItem('erp_dashboard_path', '/admin');
        localStorage.setItem('erp_user_role', 'super_admin');
        navigate('/admin');
      } else if (user.institution?.slug) {
        const path = `/app/${user.institution.slug}`;
        localStorage.setItem('erp_dashboard_path', path);
        localStorage.setItem('erp_user_role', user.role || 'institution_owner');
        navigate(path);
      } else {
        navigate('/');
      }
    } catch (err: any) {
      // Local preview fallback when Laravel backend is not running locally
      const idLower = identifier.trim().toLowerCase();
      if ((idLower === 'admin@trafiloop.org' || idLower === 'superadmin') && password === 'ChangeMe@123!') {
        localStorage.setItem('erp_auth_token', 'demo-super-admin-token');
        localStorage.setItem('erp_dashboard_path', '/admin');
        localStorage.setItem('erp_user_role', 'super_admin');
        showToast('success', 'Welcome Super Admin', 'Signed in to Super Admin Control Panel.');
        navigate('/admin');
        return;
      }
      if ((idLower === 'school@example.com' || idLower === 'schooladmin') && password === 'School@123!') {
        localStorage.setItem('erp_auth_token', 'demo-school-admin-token');
        localStorage.setItem('erp_dashboard_path', '/app/demo-school');
        localStorage.setItem('erp_user_role', 'institution_owner');
        showToast('success', 'Welcome School Admin', 'Signed in to Demo School Workspace.');
        navigate('/app/demo-school');
        return;
      }
      showToast('error', 'Sign In Failed', err?.response?.data?.message || 'Invalid credentials.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <SplitAuthLayout title="Sign In to Your Account" subtitle="Access your institution, teacher, parent, or admin portal.">
      <form onSubmit={handleSubmit} className="space-y-4">
        <div>
          <label className="block text-xs font-semibold text-slate-700">Email or Username</label>
          <div className="relative mt-1">
            <Mail className="pointer-events-none absolute left-3.5 top-3 h-4 w-4 text-slate-400" />
            <input
              required
              value={identifier}
              onChange={(e) => setIdentifier(e.target.value)}
              className="w-full rounded-xl border border-slate-300 py-2.5 pl-10 pr-3.5 text-sm focus:border-blue-600 focus:outline-none"
              placeholder="name@example.com or username"
            />
          </div>
        </div>

        <div>
          <label className="block text-xs font-semibold text-slate-700">Password</label>
          <div className="relative mt-1">
            <Lock className="pointer-events-none absolute left-3.5 top-3 h-4 w-4 text-slate-400" />
            <input
              required
              type={showPassword ? 'text' : 'password'}
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              className="w-full rounded-xl border border-slate-300 py-2.5 pl-10 pr-10 text-sm focus:border-blue-600 focus:outline-none"
              placeholder="••••••••"
            />
            <button
              type="button"
              onClick={() => setShowPassword((v) => !v)}
              className="absolute right-3 top-2.5 text-slate-400 hover:text-slate-600"
            >
              {showPassword ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
            </button>
          </div>
        </div>

        <div className="flex items-center justify-between text-xs">
          <label className="inline-flex items-center gap-2 text-slate-600">
            <input
              type="checkbox"
              checked={rememberMe}
              onChange={(e) => setRememberMe(e.target.checked)}
              className="rounded border-slate-300 text-blue-600"
            />
            Remember me
          </label>
          <Link to="/forgot-password" className="font-semibold text-blue-600 hover:underline">
            Forgot password?
          </Link>
        </div>

        <button
          type="submit"
          disabled={loading}
          className="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-blue-600 to-violet-600 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:opacity-95 disabled:opacity-60"
        >
          {loading && <Loader2 className="h-4 w-4 animate-spin" />}
          Login
        </button>

        <p className="pt-2 text-center text-xs text-slate-500">
          New institution?{' '}
          <Link to="/register-institution" className="font-semibold text-blue-600 hover:underline">
            Register Your Institution
          </Link>
        </p>

        {/* Quick Local Testing Credentials */}
        <div className="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-3.5 text-xs space-y-2">
          <p className="font-semibold text-slate-700">Testing Credentials (Click to Fill):</p>
          <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
            <button
              type="button"
              onClick={() => {
                setIdentifier('admin@trafiloop.org');
                setPassword('ChangeMe@123!');
              }}
              className="rounded-lg border border-blue-200 bg-white px-2.5 py-2 text-left hover:bg-blue-50 transition"
            >
              <p className="font-bold text-blue-700">Super Admin (Owner)</p>
              <p className="text-[11px] text-slate-500 truncate">admin@trafiloop.org</p>
            </button>
            <button
              type="button"
              onClick={() => {
                setIdentifier('school@example.com');
                setPassword('School@123!');
              }}
              className="rounded-lg border border-violet-200 bg-white px-2.5 py-2 text-left hover:bg-violet-50 transition"
            >
              <p className="font-bold text-violet-700">School Admin</p>
              <p className="text-[11px] text-slate-500 truncate">school@example.com</p>
            </button>
          </div>
        </div>
      </form>
    </SplitAuthLayout>
  );
};

export const ForgotPasswordPage: React.FC = () => {
  const navigate = useNavigate();
  const { showToast } = useToast();
  const [email, setEmail] = useState('');
  const [loading, setLoading] = useState(false);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setLoading(true);
    try {
      await apiClient.post('/auth/forgot-password', { email });
      showToast('success', 'OTP Sent', 'Check your email for the 6-digit verification code.');
      navigate(`/verify-otp?email=${encodeURIComponent(email)}`);
    } catch (err: any) {
      showToast('error', 'Error', err?.response?.data?.message || 'Could not send reset code.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <SplitAuthLayout title="Forgot password?" subtitle="No worries, we will send a 6-digit verification code to your email.">
      <form onSubmit={handleSubmit} className="space-y-4">
        <div>
          <label className="block text-xs font-semibold text-slate-700">Email</label>
          <input
            required
            type="email"
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:outline-none"
            placeholder="Enter your email"
          />
        </div>
        <button
          type="submit"
          disabled={loading}
          className="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-blue-600 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-60"
        >
          {loading && <Loader2 className="h-4 w-4 animate-spin" />}
          Send Reset Code
        </button>
        <div className="text-center">
          <Link to="/login" className="text-xs font-semibold text-slate-500 hover:text-blue-600">
            &larr; Back to log in
          </Link>
        </div>
      </form>
    </SplitAuthLayout>
  );
};

export const VerifyOtpPage: React.FC = () => {
  const [searchParams] = useSearchParams();
  const email = searchParams.get('email') ?? '';
  const navigate = useNavigate();
  const { showToast } = useToast();

  const [digits, setDigits] = useState<string[]>(['', '', '', '', '', '']);
  const [loading, setLoading] = useState(false);
  const inputRefs = useRef<(HTMLInputElement | null)[]>([]);

  const handleDigitChange = (index: number, value: string) => {
    const clean = value.replace(/\D/g, '').slice(-1);
    const next = [...digits];
    next[index] = clean;
    setDigits(next);
    if (clean && index < 5) {
      inputRefs.current[index + 1]?.focus();
    }
  };

  const handleKeyDown = (index: number, e: React.KeyboardEvent<HTMLInputElement>) => {
    if (e.key === 'Backspace' && !digits[index] && index > 0) {
      inputRefs.current[index - 1]?.focus();
    }
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    const code = digits.join('');
    if (code.length !== 6) {
      showToast('error', 'Invalid Code', 'Please enter all 6 digits.');
      return;
    }
    setLoading(true);
    try {
      await apiClient.post('/auth/verify-otp', { email, code });
      showToast('success', 'Code Verified', 'Now set your new password.');
      navigate(`/reset-password?email=${encodeURIComponent(email)}&code=${encodeURIComponent(code)}`);
    } catch (err: any) {
      showToast('error', 'Verification Failed', err?.response?.data?.message || 'Invalid or expired code.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <SplitAuthLayout
      title="Verify your email address"
      subtitle={`We sent a 6-digit code to ${email || 'your email'}. Enter it below to continue.`}
    >
      <form onSubmit={handleSubmit} className="space-y-5">
        <div className="flex justify-between gap-2">
          {digits.map((digit, idx) => (
            <input
              key={idx}
              ref={(el) => {
                inputRefs.current[idx] = el;
              }}
              type="text"
              inputMode="numeric"
              maxLength={1}
              value={digit}
              onChange={(e) => handleDigitChange(idx, e.target.value)}
              onKeyDown={(e) => handleKeyDown(idx, e)}
              className="h-12 w-12 rounded-xl border border-slate-300 text-center font-display text-xl font-bold text-slate-900 focus:border-violet-600 focus:outline-none"
            />
          ))}
        </div>
        <button
          type="submit"
          disabled={loading}
          className="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-violet-600 py-2.5 text-sm font-semibold text-white hover:bg-violet-700 disabled:opacity-60"
        >
          {loading && <Loader2 className="h-4 w-4 animate-spin" />}
          Verify
        </button>
        <div className="text-center">
          <Link to="/forgot-password" className="text-xs font-semibold text-slate-500 hover:text-blue-600">
            Resend code
          </Link>
        </div>
      </form>
    </SplitAuthLayout>
  );
};

export const ResetPasswordPage: React.FC = () => {
  const [searchParams] = useSearchParams();
  const email = searchParams.get('email') ?? '';
  const code = searchParams.get('code') ?? '';
  const navigate = useNavigate();
  const { showToast } = useToast();

  const [password, setPassword] = useState('');
  const [confirm, setConfirm] = useState('');
  const [loading, setLoading] = useState(false);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (password !== confirm) {
      showToast('error', 'Mismatch', 'Passwords do not match.');
      return;
    }
    setLoading(true);
    try {
      await apiClient.post('/auth/reset-password', {
        email,
        code,
        password,
        password_confirmation: confirm,
      });
      showToast('success', 'Password Reset', 'You can now sign in with your new password.');
      navigate('/login');
    } catch (err: any) {
      showToast('error', 'Reset Failed', err?.response?.data?.message || 'Could not reset password.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <SplitAuthLayout title="Set new password" subtitle="Must be at least 8 characters.">
      <form onSubmit={handleSubmit} className="space-y-4">
        <div>
          <label className="block text-xs font-semibold text-slate-700">New Password</label>
          <div className="relative mt-1">
            <KeyRound className="pointer-events-none absolute left-3.5 top-3 h-4 w-4 text-slate-400" />
            <input
              required
              minLength={8}
              type="password"
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              className="w-full rounded-xl border border-slate-300 py-2.5 pl-10 pr-3.5 text-sm focus:border-blue-600 focus:outline-none"
              placeholder="Minimum 8 characters"
            />
          </div>
        </div>
        <div>
          <label className="block text-xs font-semibold text-slate-700">Confirm Password</label>
          <input
            required
            minLength={8}
            type="password"
            value={confirm}
            onChange={(e) => setConfirm(e.target.value)}
            className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:outline-none"
            placeholder="Re-enter password"
          />
        </div>
        <button
          type="submit"
          disabled={loading}
          className="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-blue-600 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-60"
        >
          {loading && <Loader2 className="h-4 w-4 animate-spin" />}
          Reset password
        </button>
      </form>
    </SplitAuthLayout>
  );
};
